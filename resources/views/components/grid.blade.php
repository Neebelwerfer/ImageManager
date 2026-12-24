@props(['phoneOneColumn' => false])
<div {{ $attributes->merge(['class' => 'flex flex-col']) }}>
    @if(isset($header))
        <div class="flex flex-col justify-center p-2 sticky top-0 z-20 bg-page border-b border-line" data-testid="grid-header" data-grid-header>
            {{ $header }}
        </div>
    @endif

    {{-- Columns are exactly one card wide (256px) and as many as fit, so cards can never overlap, whatever the window width. On a phone: two per row (see .image-grid in app.css). --}}
    <div class="grid gap-2 p-1.5 mx-4 my-2 bg-panel border border-line-strong rounded min-h-96 image-grid @if($phoneOneColumn) max-md:grid-cols-1 @endif">
       {{ $slot }}
    </div>
</div>
