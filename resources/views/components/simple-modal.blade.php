@props(['name', 'formAction' => false])

<div>
    <div
        x-data="modal('{{ $name }}')"
    >
    {{-- Into the backdrop of the app layout (resources/views/layouts/app.blade.php), found by its id. --}}
    @teleport('#simple-modal-host')
            <div class="flex justify-center w-full h-full"
                x-show="isOpen"
                x-cloak
                x-transition.500ms
            >
                <div class="flex flex-col self-center bg-modal text-modal-ink" x-on:click.away="closeModal()" @if($attributes->has('x-data')) x-data="{{ $attributes->get('x-data') }}" @endif>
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
                    <div class="px-4 bg-modal text-modal-ink min-h-40 md:min-w-96">
                            {{ $content }}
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
            </div>
    @endteleport
    </div>
    @isset($modals)
        {{ $modals }}
    @endisset
</div>
