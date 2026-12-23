<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(): View
    {
        return view('notifications.index');
    }

    public function dashboard(): View
    {
        return view('dashboard.notifications.index');
    }
}
