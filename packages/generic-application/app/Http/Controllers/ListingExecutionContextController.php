<?php

namespace App\Http\Controllers;

use App\Services\RecurringIssues\ListingExecutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ListingExecutionContextController extends Controller
{
    public function __invoke(Request $request, ListingExecutionContext $context)
    {
        abort_unless($request->user()?->role === 'Admin', 403);
        $request->validate(['task' => 'required|string', 'occurrence' => 'required|date']);

        return response()->json($context->manifest($request->string('task')->toString(), CarbonImmutable::parse($request->string('occurrence')->toString())))
            ->header('Cache-Control', 'private, no-store');
    }
}
