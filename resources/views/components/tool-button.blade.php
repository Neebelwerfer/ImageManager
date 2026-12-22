@props(['type' => 'button'])

{{-- The one size of button for toolbars (folder page, categories), so rows look the same in every mode. --}}
<button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex items-center h-8 px-3 text-sm border rounded whitespace-nowrap bg-gray-700 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500 disabled:opacity-50']) }}>{{ $slot }}</button>
