<div {{ $attributes->merge(['class' => 'flex flex-col']) }}>
    @if(isset($header))
        <div class="flex flex-col justify-center p-2">
            {{ $header }}
        </div>
    @endif

    {{-- Columns are exactly one card wide (256px) and as many as fit, so cards can never overlap, whatever the window width. --}}
    <div class="grid gap-2 p-1.5 mx-4 my-2 bg-slate-300 dark:bg-gray-800 border border-black dark:border-white rounded min-h-96" style="width: 97.5%; grid-template-columns: repeat(auto-fill, 256px); justify-content: start; align-content: start;">
       {{ $slot }}
    </div>
</div>
