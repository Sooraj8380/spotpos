<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Display the main public landing page, preserving legacy /?event= QR redirects.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->filled('event')) {
            return redirect()->route('shop.index', ['event' => $request->query('event')]);
        }

        return view('user.index');
    }
}
