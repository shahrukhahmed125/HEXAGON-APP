<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        return view('admin.dashboard', compact('user'));
    }

    public function overview()
    {
        return view('admin.overview');
    }

    public function customers()
    {
        return view('admin.customers');
    }

    public function employees()
    {
        return view('admin.employees');
    }

    public function teams()
    {
        return view('admin.teams');
    }

    public function settings()
    {
        return view('admin.settings');
    }
}
