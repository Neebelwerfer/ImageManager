@props(['type' => 'button'])

{{-- The one size of button for toolbars (folder page, categories), so rows look the same in every mode. --}}
<button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex items-center h-11 px-3 md:h-8 text-sm border rounded whitespace-nowrap bg-control text-ink border-line-strong hover:bg-control-hover disabled:opacity-50']) }}>{{ $slot }}</button>
