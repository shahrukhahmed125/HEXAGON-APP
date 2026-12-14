<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileApiController extends Controller
{
    private const KINDS = ['before', 'after', 'absent', 'pressure', 'document', 'avatar', 'car'];

    public function upload(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'kind' => 'required|string|in:' . implode(',', self::KINDS),
            'file' => 'required|file|max:8192',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => $validator->errors()->first(),
                'field' => $validator->errors()->keys()[0] ?? null,
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();
        $kind = $request->input('kind');

        if (in_array($kind, ['document', 'car'], true) && !$user->hasRole('admin')) {
            return response()->json([
                'ok' => false,
                'error' => 'Only HEXAGON admins can upload documents.',
                'field' => 'kind',
            ], 403);
        }

        $file = $request->file('file');

        // Verify the upload is a real image (JPG/PNG/WebP) or, for documents, a PDF.
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 5);
        $isPdf = $head === '%PDF-';
        $info = $isPdf ? false : @getimagesize($file->getRealPath());
        $mime = $isPdf ? 'application/pdf' : ($info['mime'] ?? null);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($mime === 'application/pdf' && $kind !== 'document') {
            $mime = null;
        }
        if (!$mime || (!isset($allowed[$mime]) && $mime !== 'application/pdf')) {
            return response()->json([
                'ok' => false,
                'error' => $kind === 'document'
                    ? 'Upload a photo (JPG, PNG, WebP) or a PDF.'
                    : 'Upload a photo in JPG, PNG or WebP format.',
                'field' => 'file',
            ], 422);
        }

        $ext = $mime === 'application/pdf' ? 'pdf' : $allowed[$mime];
        $rel = 'uploads/' . now()->format('Y/m') . '/' . Str::random(24) . '.' . $ext;
        // The local disk is configured with 'throw' => false, so a failed write
        // (unwritable storage on the server) returns false instead of throwing.
        $stored = Storage::disk('local')->put($rel, file_get_contents($file->getRealPath()));
        if ($stored === false) {
            return response()->json([
                'ok' => false,
                'error' => 'The file could not be stored on the server. Please contact support.',
                'field' => 'file',
            ], 500);
        }

        $id = DB::table('files')->insertGetId([
            'user_id' => $user->id,
            'car_id' => null,
            'kind' => $kind,
            'path' => $rel,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'data' => [
                'id' => $id,
                'url' => route('file.show', $id),
            ]
        ]);
    }

    /** Stream a stored file to someone allowed to see it. */
    public function show(Request $request, $id)
    {
        $file = DB::table('files')->where('id', (int) $id)->first();

        // Files live on the private local disk; fall back to public for anything
        // stored there by older code paths.
        $disk = null;
        if ($file) {
            if (Storage::disk('local')->exists($file->path)) {
                $disk = 'local';
            } elseif (Storage::disk('public')->exists($file->path)) {
                $disk = 'public';
            }
        }

        if (!$file || !$disk) {
            abort(404);
        }

        $user = Auth::user();
        abort_unless($this->canView($user, $file), 403);

        return Storage::disk($disk)->response($file->path, null, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function canView(User $user, object $file): bool
    {
        if ($user->hasRole('admin') || (int) $file->user_id === (int) $user->id) {
            return true;
        }
        // Staff portraits are shown to customers on "Your team".
        if ($file->kind === 'avatar') {
            return true;
        }

        // Who the file depicts: the uploader, or the employee it is attached to
        // (profile photo / police document uploaded by an admin).
        $subjectUserId = (int) $file->user_id;
        $attachedEmp = DB::table('employees')->where('photo', $file->id)->orWhere('police_doc', $file->id)->first();
        if ($attachedEmp) {
            $subjectUserId = (int) $attachedEmp->user_id;
        }

        // Teams the viewer belongs to: own team + teams they supervise.
        $viewerTeamIds = collect();
        if ($user->hasRole('employee') || $user->hasRole('supervisor')) {
            $own = DB::table('employees')->where('user_id', $user->id)->value('team_id');
            if ($own) {
                $viewerTeamIds->push((int) $own);
            }
            if ($user->hasRole('supervisor')) {
                $viewerTeamIds = $viewerTeamIds->merge(DB::table('teams')->where('supervisor_id', $user->id)->pluck('id'));
            }
            $viewerTeamIds = $viewerTeamIds->map(fn ($t) => (int) $t)->unique()->values();
        }

        // 1) Staff: photos uploaded by, or attached to, someone on their teams.
        if ($viewerTeamIds->isNotEmpty()) {
            $subjectTeam = DB::table('employees')->where('user_id', $subjectUserId)->value('team_id');
            if ($subjectTeam && $viewerTeamIds->contains((int) $subjectTeam)) {
                return true;
            }
            // Visit photos (before/after/absent) and car photos on team cars.
            $onTeamVisit = DB::table('visits as v')->join('cars as c', 'c.id', '=', 'v.car_id')
                ->whereIn('c.team_id', $viewerTeamIds)
                ->where(fn ($q) => $q->where('v.before_photo', $file->id)->orWhere('v.after_photo', $file->id)->orWhere('v.absent_photo', $file->id))
                ->exists();
            if ($onTeamVisit) {
                return true;
            }
            if (DB::table('cars')->whereIn('team_id', $viewerTeamIds)->where('photo', $file->id)->exists()) {
                return true;
            }
        }

        // 2) Customers: photos from employees on their car's team, plus anything
        //    attached to their own cars or those cars' visits.
        if ($user->hasRole('customer')) {
            $customerId = DB::table('customers')->where('user_id', $user->id)->value('id');
            if ($customerId) {
                $onTeam = DB::table('cars as c')
                    ->join('employees as e', 'e.team_id', '=', 'c.team_id')
                    ->where('c.customer_id', $customerId)
                    ->where('e.user_id', $subjectUserId)
                    ->exists();
                if ($onTeam) {
                    return true;
                }
                $carIds = DB::table('cars')->where('customer_id', $customerId)->pluck('id');
                if ($carIds->isNotEmpty()) {
                    if (DB::table('cars')->whereIn('id', $carIds)->where('photo', $file->id)->exists()) {
                        return true;
                    }
                    $onVisit = DB::table('visits')->whereIn('car_id', $carIds)
                        ->where(fn ($q) => $q->where('before_photo', $file->id)->orWhere('after_photo', $file->id)->orWhere('absent_photo', $file->id))
                        ->exists();
                    if ($onVisit) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
