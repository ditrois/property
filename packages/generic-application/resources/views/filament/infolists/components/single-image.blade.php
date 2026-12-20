@php
    use Illuminate\Support\Facades\Storage;
    
    $imageUrl = $getState();
    $label = $getLabel();
    
    // If $imageUrl is an array, use the first item
    if (is_array($imageUrl)) {
        $imageUrl = $imageUrl[0] ?? null;
    }
    
    // Generate URL
    if ($imageUrl) {
        $imageUrl = media_url($imageUrl);
    }
@endphp

@if($imageUrl)
    <div style="margin-bottom: 1.5rem;">
        <h3 style="font-size: 1.125rem; font-weight: 500; margin-bottom: 1rem; color: #1f2937;">{{ $label }}</h3>
        <div style="max-width: 100%;">
            <div style="border-radius: 0.5rem; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);">
                <a href="{{ $imageUrl }}" data-fancybox="single-image" style="display: block;">
                    <img 
                        src="{{ $imageUrl }}" 
                        alt="{{ $label }}"
                        style="width: 100%; height: auto; max-height: 80vh; object-fit: contain; display: block;"
                        loading="lazy"
                        onerror="this.onerror=null; this.style.display='none'; document.getElementById('fallback-{{ md5($imageUrl) }}').style.display='block';"
                    >
                </a>
                
                <div id="fallback-{{ md5($imageUrl) }}" style="display: none; padding: 1rem; background-color: #fef2f2; border-radius: 0.375rem; margin-top: 0.5rem;">
                    <p style="color: #dc2626; margin: 0 0 0.5rem 0;">
                        Failed to load image.
                    </p>
                    <a href="{{ $imageUrl }}" target="_blank" style="display: inline-block; color: #3b82f6; text-decoration: none; font-size: 0.875rem;">
                        Open in new tab
                    </a>
                </div>
            </div>
        </div>
    </div>
@else
    <div style="color: #6b7280; font-style: italic; padding: 0.5rem 0;">No image available</div>
@endif
