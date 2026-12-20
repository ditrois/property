@php
    $buyers = matching_buyers_for_property($getRecord());
@endphp

@if ($buyers->isEmpty())
    <div class="text-sm text-gray-500">Belum ada buyer yang cocok berdasarkan preferensi.</div>
@else
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Nama</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Budget</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Luas Tanah</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">WhatsApp</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($buyers as $buyer)
                    @php
                        $waNumber = preg_replace('/[^0-9]/', '', $buyer->whatsapp_number ?? '');
                        $waNumber = ltrim($waNumber, '0');
                    @endphp
                    <tr>
                        <td class="px-3 py-2">
                            <a class="text-indigo-600 hover:underline"
                               href="{{ route('filament.dashboard.resources.people.view', ['record' => $buyer]) }}">
                                {{ $buyer->name }}
                            </a>
                        </td>
                        <td class="px-3 py-2">
                            @if ($buyer->min_budget || $buyer->max_budget)
                                Rp {{ number_format($buyer->min_budget ?? 0, 0, ',', '.') }} - Rp {{ number_format($buyer->max_budget ?? 0, 0, ',', '.') }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            @if ($buyer->min_luas_tanah || $buyer->max_luas_tanah)
                                {{ $buyer->min_luas_tanah ?? 0 }} - {{ $buyer->max_luas_tanah ?? 0 }} m²
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            @if ($waNumber)
                                <a class="inline-flex items-center gap-1 px-3 py-1 rounded-md bg-green-600 text-white hover:bg-green-700"
                                   href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener">
                                    WhatsApp
                                </a>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
