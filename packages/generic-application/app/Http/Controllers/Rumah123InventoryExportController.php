<?php

namespace App\Http\Controllers;

use App\Services\RecurringIssues\Rumah123Register;
use Illuminate\Http\Request;

class Rumah123InventoryExportController extends Controller
{
    public function __invoke(Request $request, Rumah123Register $register)
    {
        abort_unless($request->user()?->role === 'Admin', 403);
        if ($request->boolean('download')) {
            return response()->streamDownload(fn () => print (json_encode($register->manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
                'rumah123-register.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
        }

        return response()->json($register->manifest())->header('Cache-Control', 'private, no-store');
    }
}
