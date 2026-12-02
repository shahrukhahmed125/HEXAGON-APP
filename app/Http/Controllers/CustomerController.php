<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        return view('customer.dashboard', compact('user'));
    }

    public function today()
    {
        return view('customer.today');
    }

    public function calendar()
    {
        return view('customer.calendar');
    }

    public function perks()
    {
        return view('customer.perks');
    }

    public function billing()
    {
        return view('customer.billing');
    }

    public function profile()
    {
        return view('customer.profile');
    }
}
