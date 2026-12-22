@extends('layouts.app')

@section('title', 'API Documentation - Devi Property Bali')

@section('content')
    <section class="bg-slate-900 text-white pt-32 pb-12 sm:pt-40 sm:pb-16">
        <div class="max-w-5xl mx-auto px-5 sm:px-8">
            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Developer</p>
            <h1 class="font-display text-3xl sm:text-4xl mt-4">API Reference</h1>
            <p class="mt-3 text-sm text-slate-300">
                JSON API mounted under <code class="bg-slate-800 px-1.5 py-0.5 rounded">/api/v1</code>.
                Catalogue reads are public; internal reads and writes require the existing bearer token (<code>API_WRITE_TOKEN</code>).
            </p>
        </div>
    </section>

    <section class="bg-white">
        <div class="max-w-5xl mx-auto px-5 sm:px-8 py-12 sm:py-16 api-docs">

            <h2>Authentication</h2>
            <p>
                Internal resource reads and write endpoints (<code>POST</code>, <code>PUT</code>, <code>PATCH</code>, <code>DELETE</code>)
                require a bearer token in the <code>Authorization</code> header or in the
                <code>X-API-Token</code> header. The token comes from the
                <code>API_WRITE_TOKEN</code> environment variable on the server.
            </p>
<pre><code>curl -X POST {{ url('/api/v1/people') }} \
  -H "Authorization: Bearer $API_WRITE_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name":"Pak Budi","whatsapp_number":"+62811...","category":"Buyer"}'</code></pre>
            <p>
                Only the property catalogue, category/location catalogue, public auction Marketplace contract and deliberately public Loker API remain unauthenticated.
                Buyer records, finance, transactions, accounts and operational records require the token.
                Tokens in query strings are not accepted. CORS does not grant authentication or access to internal data.
            </p>

            <h2>Listing endpoints</h2>
            <p>All list endpoints support:</p>
            <ul>
                <li><code>?per_page=N</code> — page size, 1–100 (default 20).</li>
                <li><code>?page=N</code> — page number.</li>
                <li><code>?filter[field]=value</code> — exact-match filter on any fillable column.</li>
                <li><code>?q=keyword</code> — substring search across <code>title</code>, <code>name</code>, <code>caption</code>, <code>username</code> when those columns exist.</li>
                <li><code>?sort_by=column&sort_dir=asc|desc</code> — order by any fillable column or <code>id</code>, <code>created_at</code>, <code>updated_at</code>.</li>
            </ul>

            <h2>Specialised endpoints</h2>
            <p>
                A few resources have richer read endpoints in addition to the generic CRUD below:
            </p>
            <ul>
                <li><code>GET /api/v1/meta</code> — site info + category and location filter trees.</li>
                <li><code>GET /api/v1/categories</code> — categories with descendant-aggregated counts.</li>
                <li><code>GET /api/v1/locations</code> — full location tree with counts.</li>
                <li><code>GET /api/v1/properties</code>, <code>GET /api/v1/properties/{slug-or-id}</code> — full public property catalog with filters/sort.</li>
                <li><code>GET /api/v1/transactions</code>, <code>GET /api/v1/transactions/{id}</code> — authenticated transaction list/detail with related People+User+Property and <code>paid_commission</code>.</li>
            </ul>

            <h2>Resources</h2>

            @foreach ($resources as $slug => $cfg)
                <h3 id="{{ $slug }}"><code>/api/v1/{{ $slug }}</code></h3>
                <p class="text-xs uppercase tracking-wider text-slate-500">
                    Model: <code>{{ $cfg['model'] }}</code>
                    @if (! empty($cfg['read_only']))
                        · <span class="text-amber-700">read-only</span>
                    @endif
                </p>

                <table class="min-w-full text-sm my-3 border border-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="text-left px-3 py-1.5 w-20">Method</th>
                            <th class="text-left px-3 py-1.5">Path</th>
                            <th class="text-left px-3 py-1.5 w-24">Auth</th>
                            <th class="text-left px-3 py-1.5">Purpose</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td class="px-3 py-1.5"><code>GET</code></td><td class="px-3 py-1.5"><code>/api/v1/{{ $slug }}</code></td><td class="px-3 py-1.5">{{ ! empty($cfg['public_read']) || $slug === 'properties' ? 'public catalogue' : 'bearer' }}</td><td class="px-3 py-1.5">Paginated list</td></tr>
                        <tr><td class="px-3 py-1.5"><code>GET</code></td><td class="px-3 py-1.5"><code>/api/v1/{{ $slug }}/{id}</code></td><td class="px-3 py-1.5">{{ ! empty($cfg['public_read']) || $slug === 'properties' ? 'public catalogue' : 'bearer' }}</td><td class="px-3 py-1.5">Single record</td></tr>
                        @if (empty($cfg['read_only']))
                            <tr><td class="px-3 py-1.5"><code>POST</code></td><td class="px-3 py-1.5"><code>/api/v1/{{ $slug }}</code></td><td class="px-3 py-1.5">bearer</td><td class="px-3 py-1.5">Create</td></tr>
                            <tr><td class="px-3 py-1.5"><code>PUT/PATCH</code></td><td class="px-3 py-1.5"><code>/api/v1/{{ $slug }}/{id}</code></td><td class="px-3 py-1.5">bearer</td><td class="px-3 py-1.5">Update</td></tr>
                            <tr><td class="px-3 py-1.5"><code>DELETE</code></td><td class="px-3 py-1.5"><code>/api/v1/{{ $slug }}/{id}</code></td><td class="px-3 py-1.5">bearer</td><td class="px-3 py-1.5">Delete</td></tr>
                        @endif
                    </tbody>
                </table>

                <p class="text-sm text-slate-700">
                    <strong>Fillable fields:</strong>
                    @foreach ($cfg['fillable'] as $field)
                        <code>{{ $field }}</code>@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endforeach
        </div>
    </section>
@endsection

@push('styles')
<style>
    .api-docs h2 { font-family: 'Fraunces', Georgia, serif; font-size: 1.5rem; margin-top: 2.5rem; margin-bottom: .75rem; color: #0f172a; }
    .api-docs h3 { font-weight: 600; font-size: 1rem; margin-top: 1.75rem; margin-bottom: .5rem; color: #0f172a; }
    .api-docs p, .api-docs li { color: #334155; font-size: .9375rem; line-height: 1.7; }
    .api-docs p { margin-bottom: 1rem; }
    .api-docs ul { list-style: disc; padding-left: 1.25rem; margin-bottom: 1rem; }
    .api-docs li { margin-bottom: .375rem; }
    .api-docs code { background: #f1f5f9; padding: .1rem .35rem; border-radius: .25rem; font-size: .85em; }
    .api-docs pre { background: #0f172a; color: #e2e8f0; padding: 1rem; border-radius: .5rem; overflow-x: auto; margin: 1rem 0; font-size: .8rem; }
    .api-docs pre code { background: transparent; color: inherit; padding: 0; }
    .api-docs table { border-collapse: collapse; }
    .api-docs table td, .api-docs table th { border: 1px solid #e2e8f0; }
</style>
@endpush
