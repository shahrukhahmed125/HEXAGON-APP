<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FileApiController extends Controller
{
    public function upload(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'kind' => 'required|string|in:before,after,profile,logo,document',
            'file' => 'required|file|image|max:10240', // 10MB max
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $file = $request->file('file');
        $kind = $request->input('kind');
        
        // Generate unique filename
        $filename = Str::uuid() . '.' . $file->getClientOriginalExtension();
        
        // Store file in private storage
        $path = $file->storeAs('uploads/' . $kind, $filename, 'local');
        
        // Get public URL (in real implementation, use signed URLs or proxy)
        $url = Storage::url($path);
        
        return response()->json([
            'ok' => true,
            'data' => [
                'path' => $path,
                'url' => $url,
                'filename' => $filename,
                'size' => $file->getSize(),
            ]
        ]);
    }
}
