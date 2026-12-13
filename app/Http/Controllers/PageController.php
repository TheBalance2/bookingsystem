<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    /**
     * Render the public campus facilities showcase and availability calendar page.
     */
    public function home(): View
    {
        return view('home');
    }

    /**
     * Render the booking page (auth gate, booking forms, receipt upload, My Bookings, and PDF link view).
     */
    public function booking(): View
    {
        return view('booking');
    }

    /**
     * Render the dedicated Requester Portal (Sign In/Register, My Reservations, Live Calendar, Profile & Password).
     */
    public function portal(): View
    {
        return view('portal');
    }

    /**
     * Render the staff (Administrator & Facility-In-Charge) sign-in portal.
     */
    public function admin(): View
    {
        return view('admin');
    }

    /**
     * Render the staff management portal dashboard.
     */
    public function dashboard(): View
    {
        return view('dashboard');
    }
}
