@props(['formAction' => false])

<div>
    @if($formAction)
        <form wire:submit.prevent="{{ $formAction }}">
    @endif
        @if(isset($title))
            <div class="p-4 border-b bg-modal text-modal-ink sm:px-6 sm:py-4 border-line">
                    <h3 class="text-lg font-medium leading-6 capitalize">
                        {{ $title }}
                    </h3>
                </div>
            @endif
            <div class="px-4 overflow-y-auto bg-modal text-modal-ink sm:p-6 max-h-[75vh]">
                <div class="space-y-6">
                    {{ $content }}
                </div>
            </div>
            @isset($buttons)
                <div class="flex flex-row items-center gap-2 px-4 pb-5 bg-modal-bar text-ink">
                    {{ $buttons }}
                </div>
            @endisset
    @if($formAction)
        </form>
    @endif

    @if(isset($footer))
        <div class="w-full px-4 border-t bg-modal-bar text-ink border-line sm:px-4 sm:flex">
            {{ $footer }}
        </div>
    @endif
</div>
