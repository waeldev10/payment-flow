<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class TrashController extends Controller
{
    public function index(): View
    {
        return view('dashboard.trash.index');
    }
}
