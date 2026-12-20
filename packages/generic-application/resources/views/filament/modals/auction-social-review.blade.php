<div class="space-y-3">
    <p class="font-medium">{{ $auction->title }}</p>
    <p>{{ $auction->alamat }} · {{ $auction->kota }} · {{ $auction->luas }} m²</p>
    <p>Harga limit: Rp {{ number_format($auction->harga_limit, 0, ',', '.') }} · Batas penawaran: {{ $auction->batas_akhir_penawaran?->timezone('Asia/Makassar')->format('d/m/Y H:i') ?? 'Belum tersedia' }} WITA</p>
    <p>Keputusan saat ini: {{ $auction->socialReviewLabel() }} · {{ $auction->social_review_reason }}</p>
    <div class="flex flex-wrap gap-3">
        @foreach (\App\Services\Lelang\LelangPublicLot::usablePhotos($auction, 10) as $photo)
            <a href="{{ $photo }}" target="_blank" rel="noopener noreferrer"><img src="{{ $photo }}" alt="Foto lot {{ $loop->iteration }}" class="h-32 w-auto rounded-lg" /></a>
        @endforeach
    </div>
    @if ($auction->link_gmaps)
        <a href="{{ $auction->link_gmaps }}" target="_blank" rel="noopener noreferrer">Periksa lokasi Maps</a>
    @endif
    @if ($auction->detail_url)
        <a href="{{ $auction->detail_url }}" target="_blank" rel="noopener noreferrer">Periksa sumber lelang.go.id</a>
    @endif
</div>
