<?php

namespace App\Livewire\Admin;

use App\Livewire\Forms\CreateUserForm;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class Users extends Component
{
    use WithPagination;

    public CreateUserForm $userForm;


    public function createUser()
    {
        $this->userForm->submit();
    }

    public function render()
    {
        return view('livewire.admin.users',
            [
                // Paged in the query, and the image count is one COUNT per page instead of loading every image of every user.
                'users' => User::withCount('images')->orderBy('id')->paginate(20),
            ]);
    }
}
