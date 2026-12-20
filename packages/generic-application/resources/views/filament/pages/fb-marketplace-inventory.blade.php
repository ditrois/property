<x-filament-panels::page>
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0023'))
        @php($celuk288 = app(\App\Support\PrivateAdapters::className('adapter_0007'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0023')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0512') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0306') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0007', 'AUTHORITY') }}</p>
            @if($celuk288)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0030') }}{{ $celuk288['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $celuk288['valid'] ? \App\Support\RuntimePolicy::text('texts.setting_0489') : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0417') }}</p>
            @else
                @foreach(\App\Support\PrivateAdapters::constant('adapter_0007', 'PAIRS') as $key => $pair)
                    @foreach(['owner', 'buyer'] as $side)
                        <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0007') }}{{ $key }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="celuk288Proof.{{ $key }}_{{ $side }}_at"></label>
                    @endforeach
                @endforeach
                <x-filament::button wire:click="previewCeluk288" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0374') }}</x-filament::button>
                @if($celuk288Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ json_encode($celuk288Preview) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0428') }}</p>
                    <label><input type="checkbox" wire:model.live="celuk288Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0103') }}</label>
                    <x-filament::button wire:click="applyCeluk288" wire:loading.attr="disabled" :disabled="!$celuk288Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0446') }}</x-filament::button>
                @endif
            @endif
            @error('celuk288')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0034'))
        @php($celuk290 = app(\App\Support\PrivateAdapters::className('adapter_0008'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0034')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0159') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0481') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0008', 'AUTHORITY') }}</p>
            @if($celuk290)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0014') }}{{ $celuk290['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $celuk290['valid'] ? \App\Support\RuntimePolicy::text('texts.setting_0416') : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0417') }}</p>
            @else
                @foreach(\App\Support\PrivateAdapters::constant('adapter_0008', 'PAIRS') as $key => $pair)
                    @foreach(['owner', 'buyer'] as $side)
                        <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0457') }}{{ $key }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="celuk290Proof.{{ $key }}_{{ $side }}_at"></label>
                    @endforeach
                @endforeach
                <x-filament::button wire:click="previewCeluk290" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0445') }}</x-filament::button>
                @if($celuk290Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ json_encode($celuk290Preview) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0428') }}</p>
                    <label><input type="checkbox" wire:model.live="celuk290Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0039') }}</label>
                    <x-filament::button wire:click="applyCeluk290" wire:loading.attr="disabled" :disabled="!$celuk290Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0282') }}</x-filament::button>
                @endif
            @endif
            @error('celuk290')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0038'))
        @php($saba311 = app(\App\Support\PrivateAdapters::className('adapter_0058'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0038')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0090') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0543') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0058', 'AUTHORITY') }}</p>
            @if($saba311)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0321') }}{{ $saba311['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $saba311['valid'] ? \App\Support\RuntimePolicy::text('texts.setting_0437') : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0346') }}</p>
            @else
                @foreach(\App\Support\PrivateAdapters::constant('adapter_0058', 'PAIRS') as $key => $pair)
                    @foreach(['owner', 'buyer'] as $side)
                        <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0291') }}{{ $key }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="saba311Proof.{{ $key }}_{{ $side }}_at"></label>
                    @endforeach
                @endforeach
                <x-filament::button wire:click="previewSaba311" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0348') }}</x-filament::button>
                @if($saba311Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ json_encode($saba311Preview) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0238') }}</p>
                    <label><input type="checkbox" wire:model.live="saba311Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0335') }}</label>
                    <x-filament::button wire:click="applySaba311" wire:loading.attr="disabled" :disabled="!$saba311Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0352') }}</x-filament::button>
                @endif
            @endif
            @error('saba311')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0008'))
        <section class="space-y-3 rounded-lg border p-4" data-renon302="{{ \App\Support\RuntimePolicy::text('texts.setting_0184') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0424') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0057', 'AUTHORITY') }}</p>
            @php($renon302 = app(\App\Support\PrivateAdapters::className('adapter_0057'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0008')))
            @if($renon302)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0229') }}{{ $renon302['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $renon302['valid'] ? 'Valid: ceiling4/target3; rejected C tetap count1' : 'HOLD: exact evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0450') }}</p>
            @else
                <x-filament::button wire:click="previewRenon302" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0311') }}</x-filament::button>
            @endif
            @if($renon302Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0427') }}{{ json_encode($renon302Preview) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="renon302Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0384') }}</label>
                <x-filament::button wire:click="applyRenon302" wire:loading.attr="disabled" :disabled="!$renon302Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0345') }}</x-filament::button>
            @endif
            @error('renon302')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0032'))
        <section class="space-y-3 rounded-lg border p-4" data-abianbase349="{{ \App\Support\RuntimePolicy::text('texts.setting_0466') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0210') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0012', 'AUTHORITY') }}</p>
            @php($ersa349 = app(\App\Support\PrivateAdapters::className('adapter_0012'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0032')))
            @if($ersa349)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0074') }}{{ $ersa349['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ersa349['valid'] ? 'Valid: ceiling4, target3; waived rejection counted' : 'HOLD: exact evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <x-filament::button wire:click="previewAbianbase349" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0436') }}</x-filament::button>
            @endif
            @if($abianbase349Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0479') }}{{ json_encode($abianbase349Preview) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="abianbase349Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0341') }}</label>
                <x-filament::button wire:click="applyAbianbase349" wire:loading.attr="disabled" :disabled="!$abianbase349Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0017') }}</x-filament::button>
            @endif
            @error(\App\Support\RuntimePolicy::text('texts.setting_0464'))<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0019'))
        <section class="space-y-3 rounded-lg border p-4" data-tegal351="{{ \App\Support\RuntimePolicy::text('texts.setting_0440') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0468') }}</h2>
            @php($ni351 = app(\App\Support\PrivateAdapters::className('adapter_0032')))
            <p>{{ $ni351::GUIDANCE }}</p>
            @if($ni351->receipt())
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0510') }}{{ $ni351->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($ni351->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0084') }}{{ json_encode($ni351->receipt()['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0257') }}</p>
            @else
                <x-filament::button wire:click="previewTegal351(\App\Support\RuntimePolicy::text('texts.profile_0001'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0506') }}</x-filament::button>
            @endif
            @php($ersa351 = app(\App\Support\PrivateAdapters::className('adapter_0013'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0019')))
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0013', 'AUTHORITY') }}</p>
            @if($ersa351)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0172') }}{{ $ersa351['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ersa351['valid'] ? 'Valid: ceiling4, target3; old rejection counted' : 'HOLD: exact evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <x-filament::button wire:click="previewTegal351(\App\Support\RuntimePolicy::text('texts.profile_0002'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0152') }}</x-filament::button>
            @endif
            @if($tegal351Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0544') }}{{ $tegal351Preview['kind'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ json_encode($tegal351Preview['plan']) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="tegal351Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0155') }}</label>
                <x-filament::button wire:click="applyTegal351" wire:loading.attr="disabled" :disabled="!$tegal351Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0265') }}</x-filament::button>
            @endif
            @error('tegal351')<p role="alert">{{ $message }}</p>@enderror
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0005'))
        <section class="space-y-3 rounded-lg border p-4" data-dukuhsari355="{{ \App\Support\RuntimePolicy::text('texts.setting_0491') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0068') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0014', 'AUTHORITY') }}</p>
            @php($ersa355 = app(\App\Support\PrivateAdapters::className('adapter_0014'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0005')))
            @if($ersa355)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0528') }}{{ $ersa355['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ersa355['valid'] ? 'Valid: ceiling4, target3; old rejection counted' : 'HOLD: exact evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <x-filament::button wire:click="previewDukuhsari355" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0285') }}</x-filament::button>
            @endif
            @if($dukuhsari355Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0219') }}{{ json_encode($dukuhsari355Preview) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="dukuhsari355Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0150') }}</label>
                <x-filament::button wire:click="applyDukuhsari355" wire:loading.attr="disabled" :disabled="!$dukuhsari355Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0170') }}</x-filament::button>
            @endif
            @error('dukuhsari355')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0013'))
        <section class="space-y-3 rounded-lg border p-4" data-permata356="{{ \App\Support\RuntimePolicy::text('texts.setting_0440') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0005') }}</h2>
            @php($ni356 = app(\App\Support\PrivateAdapters::className('adapter_0033')))
            <p>{{ $ni356::GUIDANCE }}</p>
            @if($ni356->receipt())
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0449') }}{{ $ni356->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($ni356->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0084') }}{{ json_encode($ni356->receipt()['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0257') }}</p>
            @else
                <x-filament::button wire:click="previewPermata356(\App\Support\RuntimePolicy::text('texts.profile_0001'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0010') }}</x-filament::button>
            @endif
            @php($ersa356 = app(\App\Support\PrivateAdapters::className('adapter_0015'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0013')))
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0015', 'AUTHORITY') }}</p>
            @if($ersa356)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0262') }}{{ $ersa356['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ersa356['valid'] ? 'Valid: ceiling4, target3; old rejection counted' : 'HOLD: exact evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <x-filament::button wire:click="previewPermata356(\App\Support\RuntimePolicy::text('texts.profile_0002'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0333') }}</x-filament::button>
            @endif
            @if($permata356Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0227') }}{{ $permata356Preview['kind'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ json_encode($permata356Preview['plan']) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="permata356Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0462') }}</label>
                <x-filament::button wire:click="applyPermata356" wire:loading.attr="disabled" :disabled="!$permata356Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0496') }}</x-filament::button>
            @endif
            @error('permata356')<p role="alert">{{ $message }}</p>@enderror
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0026'))
        @php($pak331Deletion = app(\App\Support\PrivateAdapters::className('adapter_0052')))
        @php($pak331Receipt = $pak331Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak331Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0270') }}</h2>
            <p>{{ $pak331Deletion::GUIDANCE }}</p>
            @if($pak331Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0112') }}{{ $pak331Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak331Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0025') }}{{ json_encode($pak331Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0200') }}</p>
            @else
                <x-filament::button wire:click="previewPak331Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0148') }}</x-filament::button>
                @if($pak331DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0027') }}{{ $pak331DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($pak331DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pak331DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pak331DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0538') }}</label>
                    <x-filament::button wire:click="applyPak331Deletion" wire:loading.attr="disabled" :disabled="!$pak331DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0473') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0015'))
        @php($pak334Deletion = app(\App\Support\PrivateAdapters::className('adapter_0053')))
        @php($pak334Receipt = $pak334Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak334Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0498') }}</h2>
            <p>{{ $pak334Deletion::GUIDANCE }}</p>
            @if($pak334Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0350') }}{{ $pak334Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak334Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0025') }}{{ json_encode($pak334Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0200') }}</p>
            @else
                <x-filament::button wire:click="previewPak334Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0409') }}</x-filament::button>
                @if($pak334DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0422') }}{{ $pak334DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($pak334DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pak334DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pak334DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0432') }}</label>
                    <x-filament::button wire:click="applyPak334Deletion" wire:loading.attr="disabled" :disabled="!$pak334DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0505') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0004'))
        @php($pak330Deletion = app(\App\Support\PrivateAdapters::className('adapter_0051')))
        @php($pak330Receipt = $pak330Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak330Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0305') }}</h2>
            <p>{{ $pak330Deletion::GUIDANCE }}</p>
            @if($pak330Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0180') }}{{ $pak330Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak330Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0025') }}{{ json_encode($pak330Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0200') }}</p>
            @else
                <x-filament::button wire:click="previewPak330Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0064') }}</x-filament::button>
                @if($pak330DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0033') }}{{ $pak330DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($pak330DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pak330DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pak330DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0315') }}</label>
                    <x-filament::button wire:click="applyPak330Deletion" wire:loading.attr="disabled" :disabled="!$pak330DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0016') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0011'))
        @php($ni347Deletion = app(\App\Support\PrivateAdapters::className('adapter_0030')))
        @php($ni347Receipt = $ni347Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ni347Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0492') }}</h2>
            <p>{{ $ni347Deletion::GUIDANCE }}</p>
            @if($ni347Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0486') }}{{ $ni347Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $ni347Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0025') }}{{ json_encode($ni347Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0200') }}</p>
            @else
                <x-filament::button wire:click="previewNi347Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0012') }}</x-filament::button>
                @if($ni347DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0085') }}{{ $ni347DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($ni347DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($ni347DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="ni347DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0079') }}</label>
                    <x-filament::button wire:click="applyNi347Deletion" wire:loading.attr="disabled" :disabled="!$ni347DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0130') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0035'))
        @php($ni367Deletion = app(\App\Support\PrivateAdapters::className('adapter_0035')))
        @php($ni367Receipt = $ni367Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ni367Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0444') }}</h2>
            <p>{{ $ni367Deletion::GUIDANCE }}</p>
            @if($ni367Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0072') }}{{ $ni367Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $ni367Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0025') }}{{ json_encode($ni367Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0200') }}</p>
            @else
                <x-filament::button wire:click="previewNi367Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0465') }}</x-filament::button>
                @if($ni367DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0081') }}{{ $ni367DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($ni367DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($ni367DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="ni367DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0501') }}</label>
                    <x-filament::button wire:click="applyNi367Deletion" wire:loading.attr="disabled" :disabled="!$ni367DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0141') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'))
        <section class="space-y-3 rounded-lg border p-4" data-ni282-reservation="{{ \App\Support\RuntimePolicy::text('texts.setting_0228') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0461') }}</h2>
            @php($ni282Decision = app(\App\Support\PrivateAdapters::className('adapter_0024'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0016')))
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0024', 'AUTHORITY') }}</p>
            @if($ni282Decision)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0225') }}{{ $ni282Decision['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ni282Decision['valid'] ? 'Valid: tepat satu reservasi owner-reported deleted' : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <x-filament::button wire:click="previewNi282Reservation" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0191') }}</x-filament::button>
                @if($ni282ReservationPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0020') }}{{ json_encode($ni282ReservationPreview) }}</p>
                    <label class="block"><input type="checkbox" wire:model.live="ni282ReservationConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0298') }}</label>
                    <x-filament::button wire:click="applyNi282Reservation" wire:loading.attr="disabled" :disabled="!$ni282ReservationConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0133') }}</x-filament::button>
                @endif
            @endif
            @error('ni282Reservation')<p role="alert">{{ $message }}</p>@enderror
        </section>
        <section class="space-y-3 rounded-lg border p-4" data-ersa282-alias="{{ \App\Support\RuntimePolicy::text('texts.setting_0349') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0292') }}</h2>
            @php($ersa282Alias = app(\App\Support\PrivateAdapters::className('adapter_0021'))->link(\App\Support\RuntimePolicy::integer('integers.lookup_0001')))
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0021', 'GUIDANCE') }}</p>
            @if($ersa282Alias)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0043') }}{{ $ersa282Alias['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ersa282Alias['valid'] ? 'Valid: satu underlying offer' : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0091') }}<input aria-label="Alias Ersa282 owner proof" wire:model="alias282Proof.owner_at"></label>
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0004') }}<input aria-label="Alias Ersa282 buyer proof" wire:model="alias282Proof.buyer_at"></label>
                <x-filament::button wire:click="previewAlias282" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0206') }}</x-filament::button>
                @if($alias282Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0527') }}{{ json_encode($alias282Preview) }}</p>
                    <label class="block"><input type="checkbox" wire:model.live="alias282Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0511') }}</label>
                    <x-filament::button wire:click="applyAlias282" wire:loading.attr="disabled" :disabled="!$alias282Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0288') }}</x-filament::button>
                @endif
            @endif
            @error('legacyAlias')<p role="alert">{{ $message }}</p>@enderror
        </section>
        <section class="space-y-3 rounded-lg border p-4" data-pakyan282-deletion="{{ \App\Support\RuntimePolicy::text('texts.setting_0438') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0194') }}</h2>
            @php($pak282 = app(\App\Support\PrivateAdapters::className('adapter_0049')))
            <p>{{ $pak282::GUIDANCE }}</p>
            @if($pak282->receipt())
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0205') }}{{ $pak282->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($pak282->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0371') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan282Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0160') }}</x-filament::button>
                @if($pakyan282Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0083') }}{{ json_encode($pakyan282Preview) }}</p>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan282Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0363') }}</label>
                    <x-filament::button wire:click="applyPakyan282Deletion" wire:loading.attr="disabled" :disabled="!$pakyan282Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0394') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0025'))
        <section class="space-y-3 rounded-lg border p-4" data-mengwi279="{{ \App\Support\RuntimePolicy::text('texts.setting_0164') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0250') }}</h2>
            @php($ni279 = app(\App\Support\PrivateAdapters::className('adapter_0023'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0025')))
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0023', 'GUIDANCE') }}</p>
            @if($ni279)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0267') }}{{ $ni279['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $ni279['valid'] ? 'Valid: satu existing offer, ceiling3 tetap' : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
            @else
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0060') }}<input aria-label="Ni279 owner proof" type="text" wire:model="mengwi279Proof.owner_at"></label>
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0485') }}<input aria-label="Ni279 buyer proof" type="text" wire:model="mengwi279Proof.buyer_at"></label>
                <x-filament::button wire:click="previewMengwi279(\App\Support\RuntimePolicy::text('texts.profile_0003'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0455') }}</x-filament::button>
            @endif
            @php($pak279 = app(\App\Support\PrivateAdapters::className('adapter_0048')))
            <p>{{ $pak279::GUIDANCE }}</p>
            @if($pak279->receipt())
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0448') }}{{ $pak279->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($pak279->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0371') }}</p>
            @else
                <x-filament::button wire:click="previewMengwi279(\App\Support\RuntimePolicy::text('texts.profile_0004'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0095') }}</x-filament::button>
            @endif
            @if($mengwi279Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0293') }}{{ $mengwi279Preview['kind'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ json_encode($mengwi279Preview['plan']) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="mengwi279Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0078') }}</label>
                <x-filament::button wire:click="applyMengwi279" wire:loading.attr="disabled" :disabled="!$mengwi279Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0224') }}</x-filament::button>
            @endif
            @error('mengwi279')<p role="alert">{{ $message }}</p>@enderror
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0030'))
        <section class="space-y-3 rounded-lg border p-4" data-c2n277-deletion="{{ \App\Support\RuntimePolicy::text('texts.setting_0438') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0003') }}</h2>
            @foreach([\App\Support\RuntimePolicy::text('texts.profile_0005') => \App\Support\PrivateAdapters::className('adapter_0011'), \App\Support\RuntimePolicy::text('texts.profile_0006') => \App\Support\PrivateAdapters::className('adapter_0047')] as $profile => $deletionClass)
                @php($exactDeletion = app($deletionClass))
                <p>{{ $exactDeletion::GUIDANCE }}</p>
                @if($exactDeletion->receipt())
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0212') }}{{ $profile }}{{ \App\Support\RuntimePolicy::text('texts.setting_0452') }}{{ $exactDeletion->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($exactDeletion->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0037') }}</p>
                @else
                    <x-filament::button wire:click="previewC2n277Deletion('{{ $profile }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0134') }}{{ $profile }}</x-filament::button>
                @endif
            @endforeach
            @if($c2n277DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0451') }}{{ $c2n277DeletionPreview['profile'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ json_encode($c2n277DeletionPreview['plan']) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="c2n277DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0239') }}</label>
                <x-filament::button wire:click="applyC2n277Deletion" wire:loading.attr="disabled" :disabled="!$c2n277DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0036') }}</x-filament::button>
            @endif
            @error('c2n277Deletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0017'))
        <section class="space-y-3 rounded-lg border p-4" data-beng276="{{ \App\Support\RuntimePolicy::text('texts.setting_0338') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0503') }}</h2>
            @foreach([\App\Support\RuntimePolicy::text('texts.profile_0005') => \App\Support\PrivateAdapters::className('adapter_0001'), \App\Support\RuntimePolicy::text('texts.profile_0007') => \App\Support\PrivateAdapters::className('adapter_0003')] as $side => $serviceClass)
                @php($aliasService = app($serviceClass))
                @php($aliasReceipt = $aliasService->link(\App\Support\RuntimePolicy::integer('integers.lookup_0002')))
                <p>{{ $serviceClass::GUIDANCE }}</p>
                @if($aliasReceipt)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0132') }}{{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0272') }}{{ $aliasReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $aliasReceipt['valid'] ? 'Valid' : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0098') }}</p>
                @else
                    <label class="block">{{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0483') }}<input aria-label="{{ $side }}276 owner proof" type="text" wire:model="beng276Proof.{{ $side }}.owner_at"></label>
                    <label class="block">{{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0063') }}<input aria-label="{{ $side }}276 buyer proof" type="text" wire:model="beng276Proof.{{ $side }}.buyer_at"></label>
                    <x-filament::button wire:click="previewBeng276('{{ $side }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0395') }}{{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0274') }}</x-filament::button>
                @endif
            @endforeach
            @php($extra276 = app(\App\Support\PrivateAdapters::className('adapter_0002')))
            @php($extra276Receipt = $extra276->policy(\App\Support\RuntimePolicy::integer('integers.setting_0017')))
            <p>{{ $extra276::AUTHORITY }}</p>
            @if($extra276Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0499') }}{{ $extra276Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $extra276Receipt['valid'] ? 'Valid: ceiling4, target3' : 'HOLD: evidence changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0195') }}</p>
            @else
                <x-filament::button wire:click="previewBeng276('extra')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0208') }}</x-filament::button>
            @endif
            @php($pak276 = app(\App\Support\PrivateAdapters::className('adapter_0046')))
            <p>{{ $pak276::GUIDANCE }}</p>
            @if($pak276->receipt())
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0313') }}{{ $pak276->receipt()['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ count($pak276->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0397') }}</p>
            @else
                <x-filament::button wire:click="previewBeng276(\App\Support\RuntimePolicy::text('texts.profile_0008'))" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0046') }}</x-filament::button>
            @endif
            @if($beng276Preview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0532') }}{{ $beng276Preview['decision'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ json_encode($beng276Preview['plan']) }}</p>
                <label class="block"><input type="checkbox" wire:model.live="beng276Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0425') }}</label>
                <x-filament::button wire:click="applyBeng276" wire:loading.attr="disabled" :disabled="!$beng276Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0456') }}</x-filament::button>
            @endif
            @error('beng276')<p role="alert">{{ $message }}</p>@enderror
            @error('legacyAlias')<p role="alert">{{ $message }}</p>@enderror
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0037'))
        @php($pakyan246 = app(\App\Support\PrivateAdapters::className('adapter_0040')))
        @php($pakyan246Receipt = $pakyan246->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pakyan246::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0420') }}</h2>
            <p>{{ $pakyan246::GUIDANCE }}</p>
            @if($pakyan246Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0396') }}{{ $pakyan246Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pakyan246Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan246Receipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pakyan246Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan246" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0094') }}</x-filament::button>
                @if($pakyan246Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0001') }}{{ $pakyan246Preview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan246Preview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan246Preview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pakyan246Preview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan246Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0204') }}</label>
                    <x-filament::button wire:click="applyPakyan246" wire:loading.attr="disabled" :disabled="!$pakyan246Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0052') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0028'))
        @php($pakyan205 = app(\App\Support\PrivateAdapters::className('adapter_0039')))
        @php($pakyan205Receipt = $pakyan205->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pakyan205::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0546') }}</h2>
            <p>{{ $pakyan205::GUIDANCE }}</p>
            @if($pakyan205Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0126') }}{{ $pakyan205Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pakyan205Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan205Receipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pakyan205Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan205" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0407') }}</x-filament::button>
                @if($pakyan205Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0495') }}{{ $pakyan205Preview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan205Preview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan205Preview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pakyan205Preview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan205Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0523') }}</label>
                    <x-filament::button wire:click="applyPakyan205" wire:loading.attr="disabled" :disabled="!$pakyan205Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0536') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    <x-fb-marketplace-workflow>
    @php($service = app(\App\Support\PrivateAdapters::className('adapter_0063')))
    <p>{{ $service::EVIDENCE_GUARD }}{{ \App\Support\RuntimePolicy::text('texts.setting_0107') }}</p>
    <p data-submission-policy="{{ $service::SUBMISSION_POLICY_VERSION }}">{{ $service::SUBMISSION_GUIDANCE }}</p>
    <p data-authorization-policy="{{ $service::AUTHORIZATION_POLICY_VERSION }}">{{ $service::AUTHORIZATION_GUIDANCE }}</p>
    <p data-poster-policy="{{ $service::POSTER_POLICY_VERSION }}">{{ $service::POSTER_GUIDANCE }}</p>
    <p data-image-price-policy="{{ $service::IMAGE_PRICE_POLICY_VERSION }}">{{ $service::IMAGE_PRICE_GUIDANCE }}</p>
    @php($profiles = $service->profiles())
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0002'))
        @php($segara326 = app(\App\Support\PrivateAdapters::className('adapter_0059'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0002')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0521') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0286') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0059', 'AUTHORITY') }}</p>
            @if($segara326)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0253') }}{{ $segara326['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $segara326['valid'] ? 'Valid: dua disposition exact; ceiling3/target3 tetap.' : 'HOLD: receipt/arsip berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0271') }}</p>
                <pre class="overflow-auto text-xs">{{ json_encode($segara326, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <x-filament::button wire:click="previewSegara326" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0187') }}</x-filament::button>
                @if($segara326Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0490') }}</p>
                    <pre class="overflow-auto text-xs">{{ json_encode($segara326Preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    <label><input type="checkbox" wire:model.live="segara326Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0377') }}</label>
                    <x-filament::button wire:click="applySegara326" wire:loading.attr="disabled" :disabled="!$segara326Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0089') }}</x-filament::button>
                @endif
            @endif
            @error('segara326')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0033'))
        @php($darmasaba320 = app(\App\Support\PrivateAdapters::className('adapter_0009'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0033')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0173') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0471') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0009', 'AUTHORITY') }}</p>
            @if($darmasaba320)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0385') }}{{ $darmasaba320['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $darmasaba320['valid'] ? 'Valid: hanya reservasi25Agustus dikecualikan dari kapasitas.' : 'HOLD: arsip/receipt berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0408') }}</p>
                <pre class="overflow-auto text-xs">{{ json_encode($darmasaba320, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <x-filament::button wire:click="previewDarmasaba320" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0390') }}</x-filament::button>
                @if($darmasaba320Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0378') }}</p>
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0102') }}</p>
                    <pre class="overflow-auto text-xs">{{ json_encode($darmasaba320Preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    <label><input type="checkbox" wire:model.live="darmasaba320Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0185') }}</label>
                    <x-filament::button wire:click="applyDarmasaba320" wire:loading.attr="disabled" :disabled="!$darmasaba320Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0328') }}</x-filament::button>
                @endif
            @endif
            @error('darmasaba320')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0042'))
        @php($serongga162 = app(\App\Support\PrivateAdapters::className('adapter_0060'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0042')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0415') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0217') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0060', 'AUTHORITY') }}</p>
            @if($serongga162)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0339') }}{{ $serongga162['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $serongga162['valid'] ? 'Valid: hanya reservasi28Juli dikecualikan dari kapasitas.' : 'HOLD: arsip/receipt berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0408') }}</p>
                <pre class="overflow-auto text-xs">{{ json_encode($serongga162, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <x-filament::button wire:click="previewSerongga162" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0383') }}</x-filament::button>
                @if($serongga162Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0065') }}</p>
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0365') }}</p>
                    <pre class="overflow-auto text-xs">{{ json_encode($serongga162Preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    <label><input type="checkbox" wire:model.live="serongga162Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0519') }}</label>
                    <x-filament::button wire:click="applySerongga162" wire:loading.attr="disabled" :disabled="!$serongga162Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0106') }}</x-filament::button>
                @endif
            @endif
            @error('serongga162')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0027'))
        @php($ukir270 = app(\App\Support\PrivateAdapters::className('adapter_0062'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0027')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0182') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0181') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0062', 'AUTHORITY') }}</p>
            @if($ukir270)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0524') }}{{ $ukir270['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $ukir270['valid'] ? 'Valid: hanya reservasi14Agustus dikecualikan; ceiling4, target3aktif.' : 'HOLD: arsip/skip/receipt berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0237') }}</p>
                <pre class="overflow-auto text-xs">{{ json_encode($ukir270, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <x-filament::button wire:click="previewUkir270" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0138') }}</x-filament::button>
                @if($ukir270Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0041') }}</p>
                    <pre class="overflow-auto text-xs">{{ json_encode($ukir270Preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    <label><input type="checkbox" wire:model.live="ukir270Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0404') }}</label>
                    <x-filament::button wire:click="applyUkir270" wire:loading.attr="disabled" :disabled="!$ukir270Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0118') }}</x-filament::button>
                @endif
            @endif
            @error('ukir270')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0036'))
        @php($sinta161 = app(\App\Support\PrivateAdapters::className('adapter_0061'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0036')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0439') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0024') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0061', 'AUTHORITY') }}</p>
            @if($sinta161)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0540') }}{{ $sinta161['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $sinta161['valid'] ? 'Valid: hanya reservasi28Juli dikecualikan dari kapasitas.' : 'HOLD: arsip/receipt berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0408') }}</p>
                <pre class="overflow-auto text-xs">{{ json_encode($sinta161, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <x-filament::button wire:click="previewSinta161" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0362') }}</x-filament::button>
                @if($sinta161Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0344') }}</p>
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0370') }}</p>
                    <pre class="overflow-auto text-xs">{{ json_encode($sinta161Preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    <label><input type="checkbox" wire:model.live="sinta161Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0353') }}</label>
                    <x-filament::button wire:click="applySinta161" wire:loading.attr="disabled" :disabled="!$sinta161Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0520') }}</x-filament::button>
                @endif
            @endif
            @error('sinta161')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0380') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0357') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0010', 'GUIDANCE') }}</p>
            @php($ersa147Receipt = app(\App\Support\PrivateAdapters::className('adapter_0010'))->policy())
            @if($ersa147Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0100') }}{{ $ersa147Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $ersa147Receipt['valid'] ? 'Valid' : 'HOLD: identity/archive/proof changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0530') }}</p>
            @else
                @foreach(['july', 'august', 'september'] as $pair)
                    @foreach(['owner', 'buyer'] as $side)
                        <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0369') }}{{ $pair }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="ersa147Proof.{{ $pair }}_{{ $side }}_at"></label>
                    @endforeach
                @endforeach
                <x-filament::button wire:click="previewErsa147" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0542') }}</x-filament::button>
                @if($ersa147Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0264') }}{{ implode(', ', \App\Support\PrivateAdapters::constant('adapter_0010', 'ITEMS')) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0531') }}</p>
                    <label><input type="checkbox" wire:model.live="ersa147Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0529') }}</label>
                    <x-filament::button wire:click="applyErsa147" wire:loading.attr="disabled" :disabled="!$ersa147Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0392') }}</x-filament::button>
                @endif
            @endif
            @error('ersa147')<p role="alert">{{ $message }}</p>@enderror
        </section>
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0256') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0175') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0005', 'GUIDANCE') }}</p>
            @foreach([\App\Support\RuntimePolicy::text('texts.profile_0007') => 'Ni147 dua mapping', \App\Support\RuntimePolicy::text('texts.profile_0008') => 'Pak147 owner history'] as $kind => $label)
                @php($decision147 = app(\App\Support\PrivateAdapters::className('adapter_0005'))->policy($kind))
                @if($decision147)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0055') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0452') }}{{ $decision147['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $decision147['valid'] ? 'Valid' : 'HOLD: receipt/identity/archive changed' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0342') }}</p>
                    @if($kind === \App\Support\RuntimePolicy::text('texts.profile_0007') && !$decision147['valid'])
                        <x-filament::button wire:click="previewBlahbatuh147Time" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0201') }}</x-filament::button>
                        @if($blahbatuh147TimePreview)
                            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0477') }}</p>
                            <label><input type="checkbox" wire:model.live="blahbatuh147TimeConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0218') }}</label>
                            <x-filament::button wire:click="applyBlahbatuh147Time" wire:loading.attr="disabled" :disabled="!$blahbatuh147TimeConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0482') }}</x-filament::button>
                        @endif
                    @endif
                @else
                    @if($kind === \App\Support\RuntimePolicy::text('texts.profile_0007'))
                        @foreach(['july', 'august'] as $pair)
                            @foreach(['owner', 'buyer'] as $side)
                                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0162') }}{{ $pair }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="blahbatuh147Proof.{{ $pair }}_{{ $side }}_at"></label>
                            @endforeach
                        @endforeach
                    @endif
                    <x-filament::button wire:click="previewBlahbatuh147('{{ $kind }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ $label }}</x-filament::button>
                    @if($blahbatuh147Previews[$kind] ?? null)
                        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $blahbatuh147Previews[$kind]['native_insert_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0484') }}</p>
                        <label><input type="checkbox" wire:model.live="blahbatuh147Confirmed.{{ $kind }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0153') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0399') }}</label>
                        <x-filament::button wire:click="applyBlahbatuh147('{{ $kind }}')" wire:loading.attr="disabled" :disabled="!($blahbatuh147Confirmed[$kind] ?? false)">{{ \App\Support\RuntimePolicy::text('texts.setting_0539') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0057') }}</x-filament::button>
                    @endif
                @endif
            @endforeach
            @error('blahbatuh147')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0006'))
        @php($ni374Deletion = app(\App\Support\PrivateAdapters::className('adapter_0036')))
        @php($ni374Receipt = $ni374Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ni374Deletion::KEY }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0029') }}</h2>
            <p>{{ $ni374Deletion::GUIDANCE }}</p>
            @if($ni374Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0213') }}{{ $ni374Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $ni374Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0123') }}</p>
            @else
                <x-filament::button wire:click="previewNi374Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0494') }}</x-filament::button>
                @if($ni374DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0116') }}{{ $ni374DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0235') }}{{ json_encode($ni374DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0255') }}</p>
                    <label><input type="checkbox" wire:model.live="ni374DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0198') }}</label>
                    <x-filament::button wire:click="applyNi374Deletion" wire:loading.attr="disabled" :disabled="!$ni374DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0361') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0039'))
        @php($mandangan130 = app(\App\Support\PrivateAdapters::className('adapter_0022'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0039')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0131') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0443') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0022', 'AUTHORITY') }}</p>
            @if($mandangan130)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0082') }}{{ $mandangan130['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $mandangan130['valid'] ? 'Valid: hanya reservasi14Agustus dikecualikan dari kapasitas.' : 'HOLD: arsip/receipt berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0408') }}</p>
            @else
                <x-filament::button wire:click="previewMandangan130" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0319') }}</x-filament::button>
                @if($mandangan130Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0433') }}</p>
                    <label><input type="checkbox" wire:model.live="mandangan130Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0447') }}</label>
                    <x-filament::button wire:click="applyMandangan130" wire:loading.attr="disabled" :disabled="!$mandangan130Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0221') }}</x-filament::button>
                @endif
            @endif
            @error('mandangan130')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0001'))
        @php($beng278 = app(\App\Support\PrivateAdapters::className('adapter_0004'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0001')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0144') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0318') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0004', 'GUIDANCE') }}</p>
            @if($beng278)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0283') }}{{ $beng278['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $beng278['valid'] ? 'Valid: alias dan assignment exact, ceiling3 tetap.' : 'HOLD: identitas/status/arsip berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0303') }}</p>
            @else
                @foreach(\App\Support\PrivateAdapters::constant('adapter_0004', 'PAIRS') as $key => $pair)
                    @foreach(['owner', 'buyer'] as $side)
                        <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0287') }}{{ $key }} {{ $side }}{{ \App\Support\RuntimePolicy::text('texts.setting_0111') }}<input class="rounded border p-2" wire:model="beng278Proof.{{ $key }}_{{ $side }}_at"></label>
                    @endforeach
                @endforeach
                <x-filament::button wire:click="previewBeng278" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0504') }}</x-filament::button>
                @if($beng278Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0158') }}</p>
                    <label><input type="checkbox" wire:model.live="beng278Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0537') }}</label>
                    <x-filament::button wire:click="applyBeng278" wire:loading.attr="disabled" :disabled="!$beng278Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0105') }}</x-filament::button>
                @endif
            @endif
            @error('beng278')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0024'))
        @php($pak273 = app(\App\Support\PrivateAdapters::className('adapter_0044')))
        @php($pak273Receipt = $pak273->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak273::KEY }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0470') }}</h2>
            <p>{{ $pak273::AUTHORITY }}</p>
            @if($pak273Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0314') }}{{ $pak273Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ count($pak273->releasedItems()) === 1 ? 'Valid' : 'HOLD: arsip berubah' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0382') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan273" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0156') }}</x-filament::button>
                @if($pakyan273Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0324') }}{{ $pakyan273Preview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0222') }}{{ json_encode($pakyan273Preview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0401') }}</p>
                    <label><input type="checkbox" wire:model.live="pakyan273Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0366') }}</label>
                    <x-filament::button wire:click="applyPakyan273" wire:loading.attr="disabled" :disabled="!$pakyan273Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0058') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0041'))
        @php($kutuh305 = app(\App\Support\PrivateAdapters::className('adapter_0018'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0041')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0323') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0136') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0018', 'AUTHORITY') }}</p>
            @if($kutuh305)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0309') }}{{ $kutuh305['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $kutuh305['valid'] ? 'Valid' : 'HOLD: identitas/status berubah' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0296') }}</p>
            @else
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0071') }}<input class="w-full rounded border p-2" wire:model="kutuh305Proof.group_url"></label>
                <label><input type="checkbox" wire:model.live="kutuh305Proof.same_group_destination_verified">{{ \App\Support\RuntimePolicy::text('texts.setting_0209') }}</label>
                <x-filament::button wire:click="previewKutuh305">{{ \App\Support\RuntimePolicy::text('texts.setting_0211') }}</x-filament::button>
                @if($kutuh305Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0426') }}</p>
                    <label><input type="checkbox" wire:model.live="kutuh305Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0347') }}</label>
                    <x-filament::button wire:click="applyKutuh305" :disabled="!$kutuh305Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0207') }}</x-filament::button>
                @endif
            @endif
            @error('kutuh305')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0030'))
        @php($c2nService = app(\App\Support\PrivateAdapters::className('adapter_0006')))
        @php($c2nPolicies = $c2nService->policies(277))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0474') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0054') }}</h2>
            <p>{{ $c2nService::GUIDANCE }}</p>
            @foreach([\App\Support\RuntimePolicy::text('texts.profile_0009') => 'Alias Ersa277', \App\Support\RuntimePolicy::text('texts.profile_0004') => 'Arsip Pakyan277 deleted', \App\Support\RuntimePolicy::text('texts.profile_0010') => 'Satu extra slot Ni277'] as $kind => $label)
                <section class="space-y-2 border-t pt-3">
                    <h3>{{ $label }}</h3>
                    @if(isset($c2nPolicies[$kind]))
                        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0055') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0452') }}{{ $c2nPolicies[$kind]['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $c2nPolicies[$kind]['valid'] ? 'Valid; semua histori tetap.' : 'HOLD: bukti/identitas berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0303') }}</p>
                    @else
                        @if($kind === \App\Support\RuntimePolicy::text('texts.profile_0009'))
                            <label>{{ \App\Support\RuntimePolicy::text('texts.setting_0120') }}<input class="rounded border p-2" wire:model="c2nProof.owner_at"></label>
                            <label>{{ \App\Support\RuntimePolicy::text('texts.setting_0467') }}<input class="rounded border p-2" wire:model="c2nProof.buyer_at"></label>
                        @endif
                        <x-filament::button wire:click="previewC2n('{{ $kind }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ $label }}</x-filament::button>
                        @if(isset($c2nPreviews[$kind]))
                            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0097') }}{{ json_encode($c2nPreviews[$kind]['definition'], JSON_UNESCAPED_SLASHES) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0303') }}</p>
                            <label><input type="checkbox" wire:model.live="c2nConfirmed.{{ $kind }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0019') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0061') }}</label>
                            <x-filament::button wire:click="applyC2n('{{ $kind }}')" wire:loading.attr="disabled" :disabled="!($c2nConfirmed[$kind] ?? false)">{{ \App\Support\RuntimePolicy::text('texts.setting_0539') }}{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0057') }}</x-filament::button>
                        @endif
                    @endif
                </section>
            @endforeach
            @error('c2n')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0022'))
        @php($legacyAlias254 = app(\App\Support\PrivateAdapters::className('adapter_0019'))->link(\App\Support\RuntimePolicy::integer('integers.lookup_0003')))
        <section class="space-y-3 rounded-lg border p-4" data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0234') }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0376') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0019', 'GUIDANCE') }}</p>
            @if($legacyAlias254)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0458') }}{{ $legacyAlias254['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $legacyAlias254['valid'] ? 'Valid: satu underlying offer.' : 'HOLD: bukti/status berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0340') }}</p>
            @else
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0045') }}<input class="rounded border p-2" wire:model="legacyAlias254Proof.owner_at"></label>
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0121') }}<input class="rounded border p-2" wire:model="legacyAlias254Proof.buyer_at"></label>
                <x-filament::button wire:click="previewLegacyAlias254" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0460') }}</x-filament::button>
                @if($legacyAlias254Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0475') }}</p>
                    <label class="block"><input type="checkbox" wire:model.live="legacyAlias254Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0202') }}</label>
                    <x-filament::button wire:click="applyLegacyAlias254" wire:loading.attr="disabled" :disabled="!$legacyAlias254Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0356') }}</x-filament::button>
                @endif
            @endif
            @error('legacyAlias')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'))
        @php($ni275Continuation = app(\App\Support\PrivateAdapters::className('adapter_0025'))->policy(\App\Support\RuntimePolicy::integer('integers.setting_0010')))
        <section data-policy="{{ \App\Support\RuntimePolicy::text('texts.setting_0124') }}">
            <h2>{{ \App\Support\RuntimePolicy::text('texts.setting_0122') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0025', 'GUIDANCE') }}</p>
            @if($ni275Continuation)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0035') }}{{ $ni275Continuation['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $ni275Continuation['valid'] ? 'Valid: target3, ceiling4; permanent skip tetap.' : 'HOLD: bukti/identitas berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0022') }}</p>
            @else
                @foreach(['july_owner_at' => 'July alias owner checked at', 'july_buyer_at' => 'July alias buyer checked at', 'august_owner_at' => 'August reference owner checked at', 'august_buyer_at' => 'August reference buyer checked at'] as $key => $label)
                    <label>{{ $label }}{{ \App\Support\RuntimePolicy::text('texts.setting_0056') }}<input wire:model="ni275ContinuationProof.{{ $key }}"></label>
                @endforeach
                <x-filament::button wire:click="previewNi275Continuation" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0075') }}</x-filament::button>
                @if($ni275ContinuationPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0276') }}</p>
                    <label><input type="checkbox" wire:model.live="ni275ContinuationConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0040') }}</label>
                    <x-filament::button wire:click="applyNi275Continuation" wire:loading.attr="disabled" :disabled="!$ni275ContinuationConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0231') }}</x-filament::button>
                @endif
            @endif
            @error('ni275Continuation')<p role="alert">{{ $message }}</p>@enderror
        </section>
        @php($legacyAlias275 = app(\App\Support\PrivateAdapters::className('adapter_0020'))->link(\App\Support\RuntimePolicy::integer('integers.lookup_0004')))
        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0453') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0020', 'GUIDANCE') }}</p>
            @if($legacyAlias275)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0375') }}{{ $legacyAlias275['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $legacyAlias275['valid'] ? 'Valid: satu underlying offer.' : 'HOLD: bukti/status berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0340') }}</p>
            @else
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0413') }}<input class="rounded border p-2" wire:model="legacyAlias275Proof.owner_at"></label>
                <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0242') }}<input class="rounded border p-2" wire:model="legacyAlias275Proof.buyer_at"></label>
                <x-filament::button wire:click="previewLegacyAlias275" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0142') }}</x-filament::button>
                @if($legacyAlias275Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0327') }}</p>
                    <label class="block"><input type="checkbox" wire:model.live="legacyAlias275Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0254') }}</label>
                    <x-filament::button wire:click="applyLegacyAlias275" wire:loading.attr="disabled" :disabled="!$legacyAlias275Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0429') }}</x-filament::button>
                @endif
            @endif
            @error('legacyAlias')<p role="alert">{{ $message }}</p>@enderror
        </section>
        @php($pak275Deletion = app(\App\Support\PrivateAdapters::className('adapter_0045')))
        @php($pak275Receipt = $pak275Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak275Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0047') }}</h2>
            <p>{{ $pak275Deletion::GUIDANCE }}</p>
            @if($pak275Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0326') }}{{ $pak275Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak275Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak275Receipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pak275Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan275Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0127') }}</x-filament::button>
                @if($pakyan275DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0535') }}{{ $pakyan275DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan275DeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan275DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pakyan275DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan275DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0301') }}</label>
                    <x-filament::button wire:click="applyPakyan275Deletion" wire:loading.attr="disabled" :disabled="!$pakyan275DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0066') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0029'))
        @php($pak259Deletion = app(\App\Support\PrivateAdapters::className('adapter_0041')))
        @php($pak259Receipt = $pak259Deletion->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak259Deletion::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0018') }}</h2>
            <p>{{ $pak259Deletion::GUIDANCE }}</p>
            @if($pak259Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0101') }}{{ $pak259Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak259Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak259Receipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pak259Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan259Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0244') }}</x-filament::button>
                @if($pakyan259DeletionPreview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0009') }}{{ $pakyan259DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan259DeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan259DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pakyan259DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan259DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0472') }}</label>
                    <x-filament::button wire:click="applyPakyan259Deletion" wire:loading.attr="disabled" :disabled="!$pakyan259DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0165') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0012'))
        @php($pak133History = app(\App\Support\PrivateAdapters::className('adapter_0038')))
        @php($pak133Receipt = $pak133History->receipt())
        <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak133History::KEY }}">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0275') }}</h2>
            <p>{{ $pak133History::GUIDANCE }}</p>
            @if($pak133Receipt)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0168') }}{{ $pak133Receipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak133Receipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak133Receipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pak133Receipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0354') }}</p>
            @else
                <x-filament::button wire:click="previewPakyan133" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0249') }}</x-filament::button>
                @if($pakyan133Preview)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0368') }}{{ $pakyan133Preview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan133Preview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan133Preview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                    <ul>@foreach($pakyan133Preview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                    <label class="block"><input type="checkbox" wire:model.live="pakyan133Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0297') }}</label>
                    <x-filament::button wire:click="applyPakyan133" wire:loading.attr="disabled" :disabled="!$pakyan133Confirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0189') }}</x-filament::button>
                @endif
            @endif
            @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
        </section>
    @endif
    @if($referenceForm)
        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0431') }}</h2>
            <p>{{ \App\Support\PrivateAdapters::constant('adapter_0056', 'GUIDANCE') }}</p>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0518') }}</p>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0533') }}<input class="w-full rounded border p-2" type="url" wire:model="referenceForm.marketplace_url"></label>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0403') }}<input class="w-full rounded border p-2" type="url" wire:model="referenceForm.group_url"></label>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0268') }}<input class="rounded border p-2" wire:model="referenceForm.owner_at"></label>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0387') }}<input class="rounded border p-2" wire:model="referenceForm.buyer_at"></label>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0115') }}<select class="rounded border p-2" wire:model="referenceForm.buyer_seller_id"><option value="">{{ \App\Support\RuntimePolicy::text('texts.setting_0151') }}</option>@foreach($profiles as $seller => $profile)<option value="{{ $seller }}">{{ $profile['facebookName'] }}</option>@endforeach</select></label>
            <label class="block">{{ \App\Support\RuntimePolicy::text('texts.setting_0402') }}<textarea class="w-full rounded border p-2" rows="5" wire:model="referenceForm.evidence"></textarea></label>
            <x-filament::button wire:click="previewReferenceLink" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0137') }}</x-filament::button>
            @if($referencePreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0364') }}{{ $referencePreview['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0317') }}{{ $referencePreview['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $referencePreview['reference_item'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0109') }}{{ $referencePreview['marketplace_item'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0245') }}{{ $referencePreview['group_url'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0197') }}</p>
                <label class="block"><input type="checkbox" wire:model.live="referenceConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0171') }}</label>
                <x-filament::button wire:click="applyReferenceLink" wire:loading.attr="disabled" :disabled="!$referenceConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0015') }}</x-filament::button>
            @endif
            @if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        </section>
    @endif
    @php($ownerDeletion = app(\App\Support\PrivateAdapters::className('adapter_0037')))
    @php($deletionReceipt = $ownerDeletion->receipt())
    @php($niDeletion = app(\App\Support\PrivateAdapters::className('adapter_0027')))
    @php($niDeletionReceipt = $niDeletion->receipt())
    @php($ni363Deletion = app(\App\Support\PrivateAdapters::className('adapter_0034')))
    @php($ni363DeletionReceipt = $ni363Deletion->receipt())
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0009'))
        @foreach([\App\Support\RuntimePolicy::text('texts.profile_0011') => \App\Support\PrivateAdapters::className('adapter_0031'), \App\Support\RuntimePolicy::text('texts.profile_0012') => \App\Support\PrivateAdapters::className('adapter_0054')] as $n7vName => $n7vClass)
            @php($n7vService = app($n7vClass))
            @php($n7vSeller = $n7vService->manifest()['seller_id'])
            @php($n7vReceipt = $n7vService->receipt())
            <section class="space-y-3 rounded-lg border p-4" data-n7v-policy="{{ $n7vService::KEY }}">
                <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0193') }}{{ $n7vName }}</h2>
                <p>{{ $n7vService::GUIDANCE }}</p>
                @if($n7vReceipt)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0139') }}{{ $n7vName }}{{ \App\Support\RuntimePolicy::text('texts.setting_0452') }}{{ $n7vReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0278') }}{{ count($n7vService->releasedItems()) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0386') }}</p>
                    @if($n7vName === \App\Support\RuntimePolicy::text('texts.profile_0011'))<p>{{ $n7vService->continuationValid() ? 'Valid: ceiling4/target3; rejected C tetap count1.' : 'HOLD: receipt/C/deleted evidence berubah; jangan posting.' }}</p>@endif
                @else
                    <x-filament::button wire:click="previewN7v('{{ $n7vSeller }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0373') }}{{ $n7vName }}</x-filament::button>
                    @if(!empty($n7vPreview[$n7vSeller]))
                        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0241') }}{{ $n7vPreview[$n7vSeller]['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0442') }}{{ json_encode($n7vPreview[$n7vSeller]['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                        <ul>@foreach($n7vPreview[$n7vSeller]['items'] as $n7vItem)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0412') }}{{ $n7vItem['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0157') }}{{ $n7vItem['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0247') }}{{ $n7vItem['item_id'] }}</li>@endforeach</ul>
                        <label><input type="checkbox" wire:model.live="n7vConfirmed.{{ $n7vSeller }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0487') }}{{ $n7vName }}{{ \App\Support\RuntimePolicy::text('texts.setting_0258') }}</label>
                        <x-filament::button wire:click="applyN7v('{{ $n7vSeller }}')" wire:loading.attr="disabled" :disabled="!($n7vConfirmed[$n7vSeller] ?? false)">{{ \App\Support\RuntimePolicy::text('texts.setting_0031') }}{{ $n7vName }}{{ \App\Support\RuntimePolicy::text('texts.setting_0057') }}</x-filament::button>
                    @endif
                @endif
            </section>
        @endforeach
        @error('n7v')<p role="alert">{{ $message }}</p>@enderror
    @endif
    @php($ni342Deletion = app(\App\Support\PrivateAdapters::className('adapter_0028')))
    @php($ni342DeletionReceipt = $ni342Deletion->receipt())
    @php($pak363CDeletion = app(\App\Support\PrivateAdapters::className('adapter_0055')))
    @php($pak363CDeletionReceipt = $pak363CDeletion->receipt())
    @php($pak264Deletion = app(\App\Support\PrivateAdapters::className('adapter_0043')))
    @php($pak264DeletionReceipt = $pak264Deletion->receipt())
    @php($pak263Deletion = app(\App\Support\PrivateAdapters::className('adapter_0042')))
    @php($pak263DeletionReceipt = $pak263Deletion->receipt())
    @php($beng315Deletions = [\App\Support\RuntimePolicy::text('texts.profile_0011') => app(\App\Support\PrivateAdapters::className('adapter_0026')), \App\Support\RuntimePolicy::text('texts.profile_0012') => app(\App\Support\PrivateAdapters::className('adapter_0050'))])
    @php($releasedDeletionItems = [...($deletionReceipt['items'] ?? []), ...($niDeletionReceipt['items'] ?? []), ...($ni363DeletionReceipt['items'] ?? []), ...($pak363CDeletionReceipt['items'] ?? []), ...($pak264DeletionReceipt['items'] ?? []), ...($pak263DeletionReceipt['items'] ?? []), ...($beng315Deletions[\App\Support\RuntimePolicy::text('texts.profile_0011')]->receipt()['items'] ?? []), ...($beng315Deletions[\App\Support\RuntimePolicy::text('texts.profile_0012')]->receipt()['items'] ?? []), ...(app(\App\Support\PrivateAdapters::className('adapter_0045'))->receipt()['items'] ?? [])])
    @php($releasedDeletionItems = [...$releasedDeletionItems, ...($ni342DeletionReceipt['items'] ?? [])])
    @php($releasedDeletionItems = [...$releasedDeletionItems, ...(app(\App\Support\PrivateAdapters::className('adapter_0041'))->releasedItems()), ...(app(\App\Support\PrivateAdapters::className('adapter_0044'))->releasedItems())])
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0038'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0058'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0034'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0008'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0023'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0007'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0028'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0039'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0037'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0040'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0017'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0046'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0030'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0011'))->releasedItems(), ...app(\App\Support\PrivateAdapters::className('adapter_0047'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0006'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0036'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0015'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0053'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0004'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0051'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0026'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0052'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0011'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0030'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0035'))
        @php($releasedDeletionItems = [...$releasedDeletionItems, ...app(\App\Support\PrivateAdapters::className('adapter_0035'))->releasedItems()])
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0021'))
    @php($ni342ExtraService = app(\App\Support\PrivateAdapters::className('adapter_0029')))
    @php($ni342ExtraReceipt = $ni342ExtraService->policy(\App\Support\RuntimePolicy::integer('integers.setting_0021')))
    <section class="space-y-3 rounded-lg border p-4" data-extra-slot="{{ $ni342ExtraService::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0032') }}</h2>
        <p>{{ $ni342ExtraService::GUIDANCE }}</p>
        @if($ni342ExtraReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0177') }}{{ $ni342ExtraReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0508') }}{{ $ni342ExtraReceipt['valid'] ? 'Valid: ceiling4, target3; C rejected tetap.' : 'HOLD: bukti berubah; jangan posting.' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0303') }}</p>
        @else
            <x-filament::button wire:click="previewNi342Extra" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0034') }}</x-filament::button>
            @if($ni342ExtraPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0240') }}</p>
                <label><input type="checkbox" wire:model.live="ni342ExtraConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0289') }}</label>
                <x-filament::button wire:click="applyNi342Extra" wire:loading.attr="disabled" :disabled="!$ni342ExtraConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0192') }}</x-filament::button>
            @endif
        @endif
        @error('ni342Extra')<p role="alert">{{ $message }}</p>@enderror
    </section>
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ni342Deletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0316') }}</h2>
        <p>{{ $ni342Deletion::GUIDANCE }}</p>
        @if($ni342DeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0023') }}{{ $ni342DeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $ni342DeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0469') }}{{ json_encode($ni342DeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
        @else
            <x-filament::button wire:click="previewNiWayan342Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0215') }}</x-filament::button>
            @if($niWayan342DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0406') }}{{ $niWayan342DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0343') }}{{ json_encode($niWayan342DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($niWayan342DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="niWayan342DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0273') }}</label>
                <x-filament::button wire:click="applyNiWayan342Deletion" wire:loading.attr="disabled" :disabled="!$niWayan342DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0146') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0007'))
        @foreach($beng315Deletions as $bengLabel => $bengDeletion)
            @php($bengSeller = $bengDeletion->manifest()['seller_id'])
            @php($bengReceipt = $bengDeletion->receipt())
            @php($bengPreview = $beng315DeletionPreview[$bengSeller] ?? [])
            <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $bengDeletion::KEY }}">
                <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0545') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0145') }}</h2>
                <p>{{ $bengDeletion::GUIDANCE }}</p>
                @if($bengReceipt)
                    <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0055') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0050') }}{{ $bengReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $bengReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0514') }}{{ json_encode($bengReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
                @else
                    <x-filament::button wire:click="previewBeng315Deletion('{{ $bengSeller }}')" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0435') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0179') }}</x-filament::button>
                    @if($bengPreview)
                        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0355') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0044') }}{{ $bengPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0279') }}{{ json_encode($bengPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                        <ul>@foreach($bengPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                        <label class="block"><input type="checkbox" wire:model.live="beng315DeletionConfirmed.{{ $bengSeller }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0070') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0251') }}</label>
                        <x-filament::button wire:click="applyBeng315Deletion('{{ $bengSeller }}')" wire:loading.attr="disabled" :disabled="!($beng315DeletionConfirmed[$bengSeller] ?? false)">{{ \App\Support\RuntimePolicy::text('texts.setting_0161') }}{{ $bengLabel }}{{ \App\Support\RuntimePolicy::text('texts.setting_0325') }}</x-filament::button>
                    @endif
                @endif
                @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
            </section>
        @endforeach
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0031'))
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak263Deletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0163') }}</h2>
        <p>{{ $pak263Deletion::GUIDANCE }}</p>
        @if($pak263DeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0525') }}{{ $pak263DeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak263DeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak263DeletionReceipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pak263DeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
        @else
            <x-filament::button wire:click="previewPakyan263Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0260') }}</x-filament::button>
            @if($pakyan263DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0178') }}{{ $pakyan263DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan263DeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan263DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($pakyan263DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="pakyan263DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0308') }}</label>
                <x-filament::button wire:click="applyPakyan263Deletion" wire:loading.attr="disabled" :disabled="!$pakyan263DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0246') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0020'))
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak264Deletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0099') }}</h2>
        <p>{{ $pak264Deletion::GUIDANCE }}</p>
        @if($pak264DeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0513') }}{{ $pak264DeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak264DeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak264DeletionReceipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0358') }}{{ json_encode($pak264DeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0220') }}</p>
        @else
            <x-filament::button wire:click="previewPakyan264Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0080') }}</x-filament::button>
            @if($pakyan264DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0129') }}{{ $pakyan264DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan264DeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan264DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($pakyan264DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="pakyan264DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0149') }}</label>
                <x-filament::button wire:click="applyPakyan264Deletion" wire:loading.attr="disabled" :disabled="!$pakyan264DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0500') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0003'))
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $pak363CDeletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0232') }}</h2>
        <p>{{ $pak363CDeletion::GUIDANCE }}</p>
        @if($pak363CDeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0423') }}{{ $pak363CDeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $pak363CDeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pak363CDeletionReceipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0263') }}{{ json_encode($pak363CDeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0169') }}</p>
        @else
            <x-filament::button wire:click="previewPakyan363CDeletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0488') }}</x-filament::button>
            @if($pakyan363CDeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0534') }}{{ $pakyan363CDeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0143') }}{{ $pakyan363CDeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0418') }}{{ json_encode($pakyan363CDeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($pakyan363CDeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="pakyan363CDeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0300') }}</label>
                <x-filament::button wire:click="applyPakyan363CDeletion" wire:loading.attr="disabled" :disabled="!$pakyan363CDeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0329') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ni363Deletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0002') }}</h2>
        <p>{{ $ni363Deletion::GUIDANCE }}</p>
        @if($ni363DeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0067') }}{{ $ni363DeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $ni363DeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0013') }}{{ json_encode($ni363DeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0169') }}</p>
        @else
            <x-filament::button wire:click="previewNiWayan363Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0062') }}</x-filament::button>
            @if($niWayan363DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0507') }}{{ $niWayan363DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0343') }}{{ json_encode($niWayan363DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($niWayan363DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="niWayan363DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0176') }}</label>
                <x-filament::button wire:click="applyNiWayan363Deletion" wire:loading.attr="disabled" :disabled="!$niWayan363DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0021') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @endif
    @if($propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0040'))
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $niDeletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0367') }}</h2>
        <p>{{ $niDeletion::GUIDANCE }}</p>
        @if($niDeletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0147') }}{{ $niDeletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $niDeletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0398') }}{{ json_encode($niDeletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0169') }}</p>
        @else
            <x-filament::button wire:click="previewNiWayan327Deletion" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0332') }}</x-filament::button>
            @if($niWayan327DeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0307') }}{{ $niWayan327DeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0259') }}{{ json_encode($niWayan327DeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($niWayan327DeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0360') }}{{ $item['seller_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0351') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0117') }}{{ $item['item_id'] }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="niWayan327DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0304') }}</label>
                <x-filament::button wire:click="applyNiWayan327Deletion" wire:loading.attr="disabled" :disabled="!$niWayan327DeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0330') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @endif
    <section class="space-y-3 rounded-lg border p-4" data-owner-deletion="{{ $ownerDeletion::KEY }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0299') }}</h2>
        <p>{{ $ownerDeletion::GUIDANCE }}</p>
        @if($deletionReceipt)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0049') }}{{ $deletionReceipt['applied_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0086') }}{{ $deletionReceipt['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0186') }}{{ $deletionReceipt['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0281') }}{{ $deletionReceipt['property_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0059') }}</p>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0230') }}{{ json_encode($deletionReceipt['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0096') }}</p>
        @else
            <x-filament::button wire:click="previewOwnerDeletions" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0008') }}</x-filament::button>
            @if($ownerDeletionPreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0405') }}{{ $ownerDeletionPreview['native_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0515') }}{{ $ownerDeletionPreview['archive_reference_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0277') }}{{ $ownerDeletionPreview['property_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0522') }}{{ json_encode($ownerDeletionPreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <ul>@foreach($ownerDeletionPreview['items'] as $item)<li>{{ \App\Support\RuntimePolicy::text('texts.setting_0261') }}{{ $item['property_id'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $item['item_id'] }}{{ $item['listing_id'] === null ? ' (referensi arsip; tidak membuat offer baru)' : '' }}</li>@endforeach</ul>
                <label class="block"><input type="checkbox" wire:model.live="ownerDeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0119') }}</label>
                <x-filament::button wire:click="applyOwnerDeletions" wire:loading.attr="disabled" :disabled="!$ownerDeletionConfirmed">{{ \App\Support\RuntimePolicy::text('texts.setting_0388') }}</x-filament::button>
            @endif
        @endif
        @error('ownerDeletion')<p role="alert">{{ $message }}</p>@enderror
    </section>
    @php($holdRelease = app(\App\Support\PrivateAdapters::className('adapter_0017'))->receipt())
    <section class="space-y-3 rounded-lg border p-4" data-hold-release="{{ \App\Support\PrivateAdapters::constant('adapter_0017', 'KEY') }}">
        <h2 class="font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0379') }}</h2>
        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0463') }}</p>
        @if($holdRelease)
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0188') }}{{ $holdRelease['released_at'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $holdRelease['candidate_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0110') }}{{ $holdRelease['mapping_hold_items'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0166') }}{{ $holdRelease['mapping_hold_pairs'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0269') }}</p>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0069') }}{{ $holdRelease['preserved_fields_before_sha256'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0317') }}{{ $holdRelease['preserved_fields_after_sha256'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0197') }}</p>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0414') }}{{ json_encode($holdRelease['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0077') }}</p>
        @else
            <x-filament::button wire:click="previewInternalHolds" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0509') }}</x-filament::button>
            @if($holdReleasePreview)
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0405') }}{{ $holdReleasePreview['candidate_count'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0541') }}{{ $holdReleasePreview['mapping_hold_items'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0092') }}{{ json_encode($holdReleasePreview['excluded']) }}{{ \App\Support\RuntimePolicy::text('texts.setting_0051') }}</p>
                <x-filament::button wire:click="releaseInternalHolds" wire:loading.attr="disabled" wire:confirm="{{ \App\Support\RuntimePolicy::text('texts.setting_0410') }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0334') }}</x-filament::button>
            @endif
        @endif
        @error('internalHoldRelease')<p role="alert">{{ $message }}</p>@enderror
    </section>
    <section class="space-y-3">
        <h2 class="text-xl font-semibold">{{ \App\Support\RuntimePolicy::text('texts.setting_0006') }}</h2>
        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0454') }}</p>
        <p><a class="underline" href="{{ url('/dashboard/tugas-posting-fb-marketplace') }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0400') }}</a>{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}<a class="underline" href="{{ url('/dashboard/tugas-update-fb-marketplace') }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0312') }}</a>{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}<a class="underline" href="{{ url('/dashboard/marketplace-ledger-export?ledger=marketplace-properties') }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0517') }}</a></p>
        @unless($service->imported())
            <p role="alert">{{ \App\Support\RuntimePolicy::text('texts.setting_0174') }}</p>
            <x-filament::button wire:click="importLegacy" wire:loading.attr="disabled" wire:confirm="{{ \App\Support\RuntimePolicy::text('texts.setting_0226') }}">{{ \App\Support\RuntimePolicy::text('texts.setting_0199') }}</x-filament::button>
            @error('import')<p role="alert">{{ $message }}</p>@enderror
        @endunless
        <label>{{ \App\Support\RuntimePolicy::text('texts.setting_0087') }}<input class="rounded border p-2" type="number" min="1" wire:model.live.debounce.500ms="propertyId"></label>
        @if($propertyId)<x-filament::button wire:click="openForm({{ $propertyId }})">{{ \App\Support\RuntimePolicy::text('texts.setting_0104') }}</x-filament::button>@endif
    </section>
    @if($form)
        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-semibold">{{ $editingId ? 'Observasi baru pada exact item yang sama' : 'Catat listing yang benar-benar disubmit' }}{{ \App\Support\RuntimePolicy::text('texts.setting_0359') }}{{ $form['property_id'] }}</h2>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0196') }}</p>
            <form wire:submit="saveObservation" class="space-y-3">
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0280') }}<select class="rounded border p-2" wire:model="form.seller_id"><option value="">{{ \App\Support\RuntimePolicy::text('texts.setting_0151') }}</option>@foreach($profiles as $seller => $profile)<option value="{{ $seller }}">{{ $profile['facebookName'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0411') }}{{ $profile['chromeProfile'] }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $seller }}</option>@endforeach</select></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0128') }}<input class="w-full rounded border p-2" wire:model="form.url" type="url" required></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0434') }}<select class="rounded border p-2" wire:model="form.status">@foreach(['under_review','active','rejected','unknown','sold','out_of_stock','deleted'] as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0113') }}<input class="rounded border p-2" wire:model="form.observed_at" required></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0502') }}<input class="rounded border p-2" wire:model="form.submitted_at"></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0203') }}<input class="rounded border p-2" wire:model="form.owner_verified_at"></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0214') }}<input class="rounded border p-2" wire:model="form.buyer_verified_at"></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0011') }}<select class="rounded border p-2" wire:model="form.buyer_seller_id"><option value="">{{ \App\Support\RuntimePolicy::text('texts.setting_0183') }}</option>@foreach($profiles as $seller => $profile)<option value="{{ $seller }}">{{ $profile['facebookName'] }}</option>@endforeach</select></label></div>
                <div><label>{{ \App\Support\RuntimePolicy::text('texts.setting_0167') }}<textarea class="w-full rounded border p-2" wire:model="form.evidence" rows="4" required></textarea></label></div>
                <label class="block"><input type="checkbox" wire:model="form.aligned">{{ \App\Support\RuntimePolicy::text('texts.setting_0243') }}</label>
                <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0320') }}</p>
                @if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                <x-filament::button type="submit" wire:loading.attr="disabled">{{ \App\Support\RuntimePolicy::text('texts.setting_0295') }}</x-filament::button>
            </form>
        </section>
    @endif
    @php($rows = $this->rows())
    @php($referenceLinks = collect($rows->pluck('property_id')->unique())->flatMap(fn ($id) => app(\App\Support\PrivateAdapters::className('adapter_0056'))->forProperty($id))->keyBy('reference_id'))
    <div style="overflow-x:auto">
        <table style="width:100%;text-align:left;border-collapse:collapse">
            <thead><tr><th>{{ \App\Support\RuntimePolicy::text('texts.setting_0026') }}</th><th>{{ \App\Support\RuntimePolicy::text('texts.setting_0236') }}</th><th>{{ \App\Support\RuntimePolicy::text('texts.setting_0233') }}</th><th>{{ \App\Support\RuntimePolicy::text('texts.setting_0108') }}</th><th>{{ \App\Support\RuntimePolicy::text('texts.setting_0389') }}</th></tr></thead>
            <tbody>@forelse($rows as $listing)
                <tr style="border-top:1px solid #ddd">
                    <td style="padding:12px">{{ \App\Support\RuntimePolicy::text('texts.setting_0336') }}{{ $listing->property_id }} {{ $listing->property?->title }}<br>{{ $listing->property?->status ?? 'Source unavailable' }}</td>
                    <td style="padding:12px">{{ $profiles[$listing->seller_id]['facebookName'] }}<br><a class="underline" href="{{ $listing->url }}" target="_blank" rel="noopener noreferrer">{{ $listing->item_id }}</a></td>
                    <td style="padding:12px">{{ $listing->status }}{{ \App\Support\RuntimePolicy::text('texts.setting_0073') }}{{ $listing->approval_verified ? 'owner + buyer verified' : 'belum approval terverifikasi' }}<br>{{ \App\Support\RuntimePolicy::text('texts.setting_0493') }}{{ $listing->observed_at }}<br>{{ $listing->legacy ? 'Historis; waktu asli dipertahankan.' : '' }} {{ $listing->protected ? 'SKIP/EXCEPTION/HOLD — jangan disentuh.' : '' }}@if($listing->status === 'deleted' && collect($releasedDeletionItems)->contains(fn ($item) => $item['listing_id'] === $listing->id))<p>{{ \App\Support\RuntimePolicy::text('texts.setting_0381') }}</p>@endif<details><summary>{{ \App\Support\RuntimePolicy::text('texts.setting_0028') }}</summary><p>{{ $listing->evidence }}</p><p>{{ data_get($listing->legacy_payload, 'maintenance_history.'.(count($listing->legacy_payload['maintenance_history'] ?? []) - 1).'.reason') }}</p><pre>{{ json_encode($listing->legacy_payload['_web_native_context'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td>
                    @php($accepted = app(\App\Support\PrivateAdapters::className('adapter_0016'))->acceptedSource($listing))
                    @if($referenceLinks->has($listing->id))
                        @php($link = $referenceLinks->get($listing->id))
                        <td style="padding:12px">{{ \App\Support\RuntimePolicy::text('texts.setting_0284') }}<br>{{ $link['valid'] ? 'Satu underlying offer terhubung' : 'HOLD: receipt berubah; verifikasi ulang' }}<br><a class="underline" href="{{ $link['marketplace_url'] }}" target="_blank" rel="noopener noreferrer">{{ \App\Support\RuntimePolicy::text('texts.setting_0290') }}{{ $link['marketplace_item'] }}</a><br><a class="underline" href="{{ $link['group_url'] }}" target="_blank" rel="noopener noreferrer">{{ \App\Support\RuntimePolicy::text('texts.setting_0480') }}</a><details><summary>{{ \App\Support\RuntimePolicy::text('texts.setting_0140') }}</summary><pre style="white-space:pre-wrap">{{ json_encode($link, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td>
                    @else
                    <td style="padding:12px">{{ $listing->baseline_verified ? 'Baseline terverifikasi' : ($accepted ? 'Titik awal histori diterima owner — bukan verifikasi/approval Facebook' : 'Baseline historis/belum diverifikasi') }}<pre style="white-space:pre-wrap">{{ json_encode($listing->baseline_verified ? $listing->source_snapshot : ($accepted ?? $listing->source_snapshot), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></td>
                    @endif
                    <td style="padding:12px">@unless($listing->protected)<x-filament::button wire:click="openForm({{ $listing->property_id }}, {{ $listing->id }})">{{ \App\Support\RuntimePolicy::text('texts.setting_0478') }}</x-filament::button>@if($listing->status === 'unknown' && !$listing->legacy && !$listing->submitted_at && !$referenceLinks->has($listing->id))<x-filament::button wire:click="openReferenceLink({{ $listing->id }})">{{ \App\Support\RuntimePolicy::text('texts.setting_0076') }}</x-filament::button>@endif@endunless</td>
                </tr>
            @empty<tr><td colspan="5">{{ \App\Support\RuntimePolicy::text('texts.setting_0252') }}</td></tr>@endforelse</tbody>
        </table>
    </div>
    {{ $rows->links() }}
    </x-fb-marketplace-workflow>
</x-filament-panels::page>
