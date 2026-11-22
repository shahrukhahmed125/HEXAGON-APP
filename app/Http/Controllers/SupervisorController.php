<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SupervisorController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        return view('supervisor.dashboard', compact('user'));
    }

    public function teams()
    {
        return view('supervisor.teams');
    }

    public function employees()
    {
        return view('supervisor.employees');
    }

    public function overview()
    {
        return view('supervisor.overview');
    }
}
