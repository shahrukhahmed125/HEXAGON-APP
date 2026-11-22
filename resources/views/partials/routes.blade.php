<script>
// Pass Laravel-specific data to JavaScript
window.LARAVEL_ROUTES = {
    // Auth routes
    'api.auth.me': '{{ route("api.auth.me") }}',
    'api.auth.login': '{{ route("api.auth.login") }}',
    'api.auth.logout': '{{ route("api.auth.logout") }}',
    'api.auth.setup': '{{ route("api.auth.setup") }}',
    'api.auth.profile': '{{ route("api.auth.profile") }}',
    'api.auth.password': '{{ route("api.auth.password") }}',
    
    // Customer routes
    'api.customer.home': '{{ route("api.customer.home") }}',
    'api.customer.visit': '{{ url("api/customer/visit") }}/:id',
    'api.customer.calendar': '{{ route("api.customer.calendar") }}',
    'api.customer.rate': '{{ route("api.customer.rate") }}',
    'api.customer.complaints.store': '{{ route("api.customer.complaints.store") }}',
    'api.customer.complaints.resolve': '{{ url("api/customer/complaints") }}/:id/resolve',
    'api.customer.team.member': '{{ url("api/customer/team") }}/:id',
    'api.customer.interior.cancel': '{{ route("api.customer.interior.cancel") }}',
    'api.customer.pressure.done': '{{ route("api.customer.pressure.done") }}',
    'api.customer.night.cancel': '{{ route("api.customer.night.cancel") }}',
    'api.customer.slots': '{{ route("api.customer.slots") }}',
    'api.customer.slot.change': '{{ route("api.customer.slot.change") }}',
    'api.customer.night.options': '{{ route("api.customer.night.options") }}',
    'api.customer.night.create': '{{ route("api.customer.night.create") }}',
    'api.customer.perfumes': '{{ route("api.customer.perfumes") }}',
    'api.customer.car.update': '{{ route("api.customer.car.update") }}',
    'api.customer.interior.options': '{{ route("api.customer.interior.options") }}',
    'api.customer.interior.request': '{{ route("api.customer.interior.request") }}',
    'api.customer.partners': '{{ route("api.customer.partners") }}',
    'api.customer.pass': '{{ url("api/customer/pass") }}/:id',
    'api.customer.billing': '{{ route("api.customer.billing") }}',
    'api.customer.invoice': '{{ url("api/customer/invoice") }}/:id',
    'api.customer.profile': '{{ route("api.customer.profile") }}',
    
    // Employee routes
    'api.employee.home': '{{ route("api.employee.home") }}',
    'api.employee.clock': '{{ route("api.employee.clock") }}',
    'api.employee.attendance': '{{ route("api.employee.attendance") }}',
    'api.employee.leave.index': '{{ route("api.employee.leave.index") }}',
    'api.employee.leave.store': '{{ route("api.employee.leave.store") }}',
    'api.employee.leave.cancel': '{{ url("api/employee/leave") }}/:id/cancel',
    'api.employee.profile': '{{ route("api.employee.profile") }}',
    'api.employee.visit.start': '{{ route("api.employee.visit.start") }}',
    'api.employee.visit.finish': '{{ route("api.employee.visit.finish") }}',
    'api.employee.visit.absent': '{{ route("api.employee.visit.absent") }}',
    'api.employee.pressure': '{{ route("api.employee.pressure") }}',
    
    // Admin routes
    'api.admin.dashboard': '{{ route("api.admin.dashboard") }}',
    'api.admin.areas': '{{ route("api.admin.areas") }}',
    'api.admin.customers.index': '{{ route("api.admin.customers.index") }}',
    'api.admin.customers.show': '{{ url("api/admin/customers") }}/:id',
    'api.admin.customers.store': '{{ route("api.admin.customers.store") }}',
    'api.admin.customers.renew': '{{ url("api/admin/customers") }}/:id/renew',
    'api.admin.customers.unsuspend': '{{ url("api/admin/customers") }}/:id/unsuspend',
    'api.admin.users.status': '{{ url("api/admin/users") }}/:id/status',
    'api.admin.users.invite': '{{ url("api/admin/users") }}/:id/invite',
    'api.admin.visits.status': '{{ url("api/admin/visits") }}/:id/status',
    'api.admin.cars.slot': '{{ url("api/admin/cars") }}/:id/slot',
    'api.admin.sites.slots': '{{ url("api/admin/sites") }}/:id/slots',
    'api.admin.sites.delete': '{{ url("api/admin/sites") }}/:id/delete',
    'api.admin.invoices.show': '{{ url("api/admin/invoices") }}/:id',
    'api.admin.invoices.index': '{{ route("api.admin.invoices.index") }}',
    'api.admin.invoices.store': '{{ route("api.admin.invoices.store") }}',
    'api.admin.invoices.pay': '{{ url("api/admin/invoices") }}/:id/pay',
    'api.admin.invoices.email': '{{ url("api/admin/invoices") }}/:id/email',
    'api.admin.invoices.wa_sent': '{{ url("api/admin/invoices") }}/:id/wa-sent',
    'api.admin.invoices.waive_fees': '{{ url("api/admin/invoices") }}/:id/waive-fees',
    'api.admin.invoices.void': '{{ url("api/admin/invoices") }}/:id/void',
    'api.admin.invoices.prefill': '{{ route("api.admin.invoices.prefill") }}',
    'api.admin.payroll': '{{ route("api.admin.payroll") }}',
    'api.admin.payroll.adjust': '{{ route("api.admin.payroll.adjust") }}',
    'api.admin.payroll.reopen': '{{ route("api.admin.payroll.reopen") }}',
    'api.admin.advances.delete': '{{ url("api/admin/advances") }}/:id/delete',
    'api.admin.settings': '{{ route("api.admin.settings") }}',
    'api.admin.settings.save': '{{ route("api.admin.settings.save") }}',
    'api.admin.partners.delete': '{{ url("api/admin/partners") }}/:id/delete',
    'api.admin.broadcast': '{{ route("api.admin.broadcast") }}',
    'api.admin.cron.run': '{{ route("api.admin.cron.run") }}',
    'api.admin.sample.clear': '{{ route("api.admin.sample.clear") }}',
    'api.admin.export': '{{ route("api.admin.export") }}',
    'api.admin.pressure.update': '{{ url("api/admin/pressure") }}/:id/update',
    'api.admin.test_email': '{{ route("api.admin.test_email") }}',
    'api.admin.backup': '{{ route("api.admin.backup") }}',
    
    // Notification routes
    'api.notifications.index': '{{ route("api.notifications.index") }}',
    'api.notifications.read': '{{ route("api.notifications.read") }}',
    'api.notifications.count': '{{ route("api.notifications.count") }}',
    
    // Push routes
    'api.push.key': '{{ route("api.push.key") }}',
    'api.push.subscribe': '{{ route("api.push.subscribe") }}',
    'api.push.unsubscribe': '{{ route("api.push.unsubscribe") }}',
    
    // Upload route
    'api.upload': '{{ route("api.upload") }}',
    
    // Page navigation routes
    'logout': '{{ route("logout") }}',
    'login': '{{ route("login") }}',
    'customer.dashboard': '{{ route("customer.dashboard") }}'
};
window.LARAVEL_CSRF = '{{ csrf_token() }}';
</script>
