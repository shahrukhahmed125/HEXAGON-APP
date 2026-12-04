<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'customer'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        Cache::put('hx_admin_settings', [
            'service_days' => '1,2,3,4,5,6,7', 'holidays' => '',
            'late_fee' => 500, 'late_fee_days' => 5, 'suspend_after_days' => 12,
            'plan_prices' => ['1' => 4500, '2' => 8000, '3' => 10500],
            'extra_car_price' => 3500, 'invoice_prefix' => 'HX',
        ]);
    }

    private function makeUser(string $role, string $phone, string $name = 'Test User'): User
    {
        $user = User::create([
            'name' => $name, 'phone' => $phone, 'email' => null,
            'password' => Hash::make('secret-pass-1'), 'status' => 'active',
        ]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(): array
    {
        $admin = $this->makeUser('admin', '0300-0000998', 'Admin One');
        $custUser = $this->makeUser('customer', '0300-0000997', 'Cust One');
        $customer = Customer::create([
            'user_id' => $custUser->id, 'area' => 'DHA', 'address' => '1 Test St',
            'sub_start' => now()->subDays(5)->toDateString(),
            'sub_end' => now()->addDays(25)->toDateString(),
            'auto_renew' => true, 'referral_code' => 'CUST97',
        ]);
        $car = Car::create([
            'customer_id' => $customer->id, 'plate' => 'TST-001', 'make' => 'Toyota',
            'model' => 'Corolla', 'body_type' => 'sedan', 'color' => 'White', 'year' => 2020,
            'active' => true,
        ]);
        return [$admin, $custUser, $customer, $car];
    }

    public function test_invoice_lifecycle_customer_and_admin(): void
    {
        [$admin, $custUser, $customer, $car] = $this->fixture();

        // Prefill suggests the next period + real price (1 car = 4500).
        $pre = $this->actingAs($admin)->getJson('/admin/data/invoices/prefill?customer_id=' . $customer->id)->assertOk();
        $this->assertSame(4500, $pre->json('data.price'));
        $this->assertSame('Premium Subscription, 1 car', $pre->json('data.plan'));

        // Create + send invoice.
        $created = $this->actingAs($admin)->postJson('/admin/data/invoices', [
            'customer_id' => $customer->id,
            'period_start' => now()->addDays(26)->toDateString(),
            'due_date' => now()->addDays(32)->toDateString(),
            'items' => [['label' => 'Monthly plan', 'amount' => 4500]],
            'discount' => 500,
            'send' => 1,
        ])->assertOk();
        $inv = $created->json('data.invoice');
        $this->assertSame('HX-2026-0001', $inv['number']);
        $this->assertSame(4000, $inv['total']);
        $this->assertSame('Cust One', $inv['customer']['name']);
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'invoice']);

        // Customer billing shows it.
        $bill = $this->actingAs($custUser)->getJson('/customer/data/billing')->assertOk();
        $this->assertCount(1, $bill->json('data.invoices'));
        $this->assertSame('CUST97', $bill->json('data.referral_code'));
        $this->assertSame(0, $bill->json('data.referrals'));

        // Invoice detail + public page.
        $this->actingAs($custUser)->getJson('/customer/data/invoice/' . $inv['id'])->assertOk()
            ->assertJsonPath('data.invoice.number', 'HX-2026-0001');
        parse_str(parse_url($inv['public_url'], PHP_URL_QUERY), $pq);
        $token = $pq['t'] ?? null;
        $this->get('/invoice/' . $inv['number'] . '?t=' . $token)->assertOk()->assertSee('HX-2026-0001');
        $this->get('/invoice/' . $inv['number'] . '?t=badtoken')->assertNotFound();

        // Mark paid → subscription extends to period_end, receipt notification.
        $periodEnd = now()->addDays(26)->addMonth()->subDay()->toDateString();
        $this->actingAs($admin)->postJson('/admin/data/invoices/' . $inv['id'] . '/pay', [
            'id' => $inv['id'], 'method' => 'jazzcash', 'ref' => 'TX123',
        ])->assertOk()->assertJsonPath('data.invoice.status', 'paid');
        $customer->refresh();
        $this->assertSame($periodEnd, $customer->sub_end?->toDateString());
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'receipt']);

        // Paid invoice can't be voided.
        $this->actingAs($admin)->postJson('/admin/data/invoices/' . $inv['id'] . '/void', [
            'id' => $inv['id'],
        ])->assertStatus(409);
    }

    public function test_overdue_fines_and_suspension(): void
    {
        [$admin, $custUser, $customer, $car] = $this->fixture();
        $b = app(\App\Services\Billing::class);

        // Invoice due 20 days ago → overdue notice + fines accumulate + suspension.
        $inv = $b->createInvoice($customer->id, [
            'issue_date' => now()->subDays(25)->toDateString(),
            'period_start' => now()->subDays(50)->toDateString(),
            'period_end' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(20)->toDateString(),
        ]);
        // Simulate the notice already sent 15 days ago → 3 fines due (15/5).
        DB::table('invoices')->where('id', $inv->id)->update([
            'overdue_notified_at' => now()->subDays(15),
        ]);
        $b->cronOverdue();
        $inv = DB::table('invoices')->where('id', $inv->id)->first();
        $this->assertSame(3, (int) $inv->penalties);
        // Fee lines are folded into items: subtotal 4500 + 3×500 = 6000.
        $this->assertSame(6000, (int) $inv->subtotal);
        $this->assertSame(6000, (int) $inv->total);

        // Customer sees overdue banner data in billing subscription.
        $bill = $this->actingAs($custUser)->getJson('/customer/data/billing')->assertOk();
        $this->assertNotNull($bill->json('data.subscription.overdue'));
        $this->assertSame(1500, $bill->json('data.subscription.overdue.fines'));

        // Suspend date passed (due+13 = 7 days ago) → suspended_at set on second run path.
        // suspend_date = max(due+13, notice+3) = max(-7d, -12d) = -7d → already past.
        $this->assertNotNull(DB::table('customers')->where('user_id', $custUser->id)->value('suspended_at'));

        // Waive fines → penalties cleared, fees_waived set, notification sent.
        $this->actingAs($admin)->postJson('/admin/data/invoices/' . $inv->id . '/waive-fees', [
            'id' => $inv->id,
        ])->assertOk();
        $inv = DB::table('invoices')->where('id', $inv->id)->first();
        $this->assertSame(0, (int) $inv->penalties);
        $this->assertSame(1, (int) $inv->fees_waived);
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'billing']);
    }

    public function test_mark_paid_reinstates_suspended_customer(): void
    {
        [$admin, $custUser, $customer, $car] = $this->fixture();
        DB::table('customers')->where('id', $customer->id)->update(['suspended_at' => now()]);
        $b = app(\App\Services\Billing::class);
        $inv = $b->createInvoice($customer->id, [
            'issue_date' => now()->subDays(15)->toDateString(),
            'period_start' => now()->subDays(40)->toDateString(),
            'period_end' => now()->addDays(10)->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(),
        ]);
        $this->actingAs($admin)->postJson('/admin/data/invoices/' . $inv->id . '/pay', [
            'id' => $inv->id, 'method' => 'cash',
        ])->assertOk();
        $this->assertNull(DB::table('customers')->where('user_id', $custUser->id)->value('suspended_at'));
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'billing']);
    }
}
