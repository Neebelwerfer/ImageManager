@props(['formAction' => false])

<div>
    @if($formAction)
        <form wire:submit.prevent="{{ $formAction }}">
    @endif
        @if(isset($title))
            <div class="p-4 border-b bg-slate-400 sm:px-6 sm:py-4 border-slate-900">
                    <h3 class="text-lg font-medium leading-6 text-gray-900 capitalize">
                        {{ $title }}
                    </h3>
                </div>
            @endif
            <div class="px-4 overflow-y-auto bg-slate-400 sm:p-6 max-h-[75vh]">
                <div class="space-y-6">
                    {{ $content }}
                </div>
            </div>
            @isset($buttons)
                <div class="flex flex-row items-center gap-2 px-4 pb-5 bg-slate-600">
                    {{ $buttons }}
                </div>
            @endisset
    @if($formAction)
        </form>
    @endif

    @if(isset($footer))
        <div class="w-full px-4 border-t border-black bg-slate-600 sm:px-4 sm:flex">
            {{ $footer }}
        </div>
    @endif
</div>
