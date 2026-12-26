<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new class extends Component
{
    use withPagination;

    #[Computed()]
    public function loginActivity()
    {
        // Paged in the query: only the ten rows shown are loaded.
        return Auth::user()->loginActivity()->orderByDesc('time')->paginate(10);
    }

}; ?>

<section>
    <header>
        <h2 class="text-lg font-medium text-ink ">
            {{ __('Login tries') }}
        </h2>
    </header>

    <div class="flex flex-col justify-center w-full">
        {{ $this->loginActivity->links('pagination.pages') }}
        <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-line ">
            <thead class="bg-bar ">
                <tr>
                    <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                        {{ __('IP') }}
                    </th>
                    <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                        {{ __('Date') }}
                    </th>
                    <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                        {{ __('Successful?') }}
                    </th>
                </tr>
            </thead>
            <tbody class="bg-panel divide-y divide-line ">
                @foreach ($this->loginActivity as $login)
                    <tr class="hover:bg-control-hover ">
                        <td class="px-6 py-4 text-sm font-medium text-ink  whitespace-nowrap">
                            {{ $login->ip }}
                        </td>
                        <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                            {{ $login->time }}
                        </td>
                        <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                            {{ $login->is_successful ? 'Yes' : 'No' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
</section>
