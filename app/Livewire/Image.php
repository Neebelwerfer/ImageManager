<?php

namespace App\Livewire;

use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

#[Lazy()]
class Image extends Component
{
    #[Reactive()]
    public $image;

    public $classes = '';

    public $vWidth = 'w-5/6';

    public $hWidth = 'w-3/4';

    public $vertical = true;

    public $width;


    public function placeholder()
    {
        return <<<'HTML'
        <div>
            <x-spinning-loader />
        </div>
        HTML;
    }

    public function cappedWidth()
    {
        if(!$this->vertical)
        {
            return min($this->image->width, 1000);
        }
        return min($this->image->width*0.9, 1920);
    }

    public function render()
    {
        if(!isset($this->image)) {
            return $this->placeholder();
        }

        if($this->image->width > $this->image->height) {
            $this->width = $this->vWidth;
            $this->vertical = true;
        }
        else
        {
            $this->width = $this->hWidth;
            $this->vertical = false;
        }

        return <<<'HTML'
        <div class="{{ $classes }} {{ $width }} cursor-zoom-in overflow-y-hidden" x-data="{zoom: false}" x-on:click="zoom = true" x-effect="document.body.style.overflow = zoom ? 'hidden' : ''">
            <img class="object-scale-down" width="{{ $this->cappedWidth() * 0.9 }}"  src="{{ url('images/'.$image->uuid) }}"  alt="{{ $image->name }}">

            @teleport('body')
                {{-- Inline position: fixed (not the class) as the old simple-modal teleports into the first div.fixed. Fixed to the screen so it never scrolls with the page. --}}
                {{-- Swipe changes image while zoomed too: the parent page owns next/previous. --}}
                <div class="z-50 cursor-zoom-out" style="position: fixed; inset: 0" x-cloak x-show="zoom" x-on:click="zoom = false" data-testid="zoom-overlay" x-data="swipeNav()" x-on:touchstart.passive="touchStart($event)" x-on:touchend.passive="touchEnd($event, () => $wire.$parent.nextImage(), () => $wire.$parent.previousImage())">
                    <div class="flex justify-center h-full py-2 bg-black">
                        <img class="object-scale-down" style="max-height: 100%; max-width: 100%"  src="{{ url('images/'.$image->uuid) }}"  alt="{{ $image->name }}">
                    </div>
                </div>
            @endteleport
        </div>
        HTML;
    }
}
