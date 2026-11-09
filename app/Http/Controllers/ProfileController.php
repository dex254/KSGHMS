<?php

namespace App\Http\Controllers;

use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __invoke(Request $request, ResolvedRoleCentre $resolved): View
    {
        return view('profile', [
            'user' => $request->user(),
            'resolved' => $resolved,
        ]);
    }
}
