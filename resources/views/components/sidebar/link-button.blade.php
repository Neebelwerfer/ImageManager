@props(['route' => '#'])

<li><a {{ $attributes->merge(['class' => 'w-full flex justify-center p-1 block border-t border-b border-line hover:bg-control-hover', 'href' => $route]) }} wire:navigate wire:current='bg-control-hover'>{{ $slot }}</a></li>
