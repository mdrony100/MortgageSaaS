<?php

namespace App\Http\Controllers;

use App\Services\Impersonation;
use Illuminate\Http\Request;

/** Remembers, per user, whether the first-login tour should stay hidden. */
class UserTourController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['action' => ['required', 'in:dismiss,complete']]);
        $user = $request->user();

        // A support person viewing as this user must not change the customer's own setting.
        if (! Impersonation::current($request)) {
            $column = $data['action'] === 'dismiss' ? 'tour_dismissed_at' : 'tour_completed_at';
            if ($user->{$column} === null) {
                $user->forceFill([$column => now()])->save();
            }
        }

        return ['tour_dismissed_at' => $user->tour_dismissed_at, 'tour_completed_at' => $user->tour_completed_at];
    }
}
