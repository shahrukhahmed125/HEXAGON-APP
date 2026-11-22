<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        return view('employee.dashboard', compact('user'));
    }

    public function today()
    {
        return view('employee.today');
    }

    public function clock()
    {
        return view('employee.clock');
    }

    public function leave()
    {
        return view('employee.leave');
    }

    public function profile()
    {
        return view('employee.profile');
    }
}
