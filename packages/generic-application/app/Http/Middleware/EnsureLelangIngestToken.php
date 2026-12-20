<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class EnsureLelangIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('lelang.ingest_token', '');
        $provided = (string) $request->bearerToken();

        if ($expected !== '' && $provided !== '' && hash_equals($expected, $provided)) {
            return $next($request);
        }

        if ($this->isAuthorizedGitHubIngestRun($request, $provided)) {
            return $next($request);
        }

        if ($expected === '') {
            return response()->json([
                'error' => 'Lelang ingest is not configured on this server.',
            ], 503);
        }

        return response()->json([
            'error' => 'Unauthorized: invalid ingest token.',
        ], 401);
    }

       
                                                                         
                                                                          
       
    private function isAuthorizedGitHubIngestRun(Request $request, string $provided): bool
    {
        $runId = (string) $request->header('X-GitHub-Run-ID', '');
        $repository = (string) $request->header('X-GitHub-Repository', '');

        if ($provided === '' || ! preg_match('/^\d+$/', $runId)) {
            return false;
        }

        try {
            $trustedRepository = \App\Support\RuntimePolicy::text('texts.v_eaa0ce718a2e736c64f8');
            $trustedBranch = \App\Support\RuntimePolicy::text('texts.v_e55459d2b18742ff66e5');
            $trustedWorkflow = \App\Support\RuntimePolicy::text('texts.v_613b5c67601e44b316bb');
            if ($repository !== $trustedRepository
                || ! preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/D', $trustedRepository)) {
                return false;
            }
            $response = Http::withToken($provided)
                ->acceptJson()
                ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->timeout(10)
                ->get("https://api.github.com/repos/{$trustedRepository}/actions/runs/{$runId}");

            if (! $response->successful()) {
                return false;
            }

            $run = $response->json();

            return data_get($run, 'repository.full_name') === $trustedRepository
                && data_get($run, 'head_branch') === $trustedBranch
                && data_get($run, 'path') === $trustedWorkflow
                && in_array(data_get($run, 'event'), ['push', 'workflow_dispatch'], true)
                && in_array(data_get($run, 'status'), ['queued', 'in_progress'], true);
        } catch (\Throwable) {
            return false;
        }
    }
}
