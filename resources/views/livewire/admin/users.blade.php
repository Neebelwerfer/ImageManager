<div class="relative w-full h-full overflow-hidden">

    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-ink ">
            User Management
        </h2>
    </x-slot>

    <div class="relative flex flex-col w-full h-full">
        <div class="flex justify-center w-full">
            <div class="p-1.5 mx-4 my-2 overflow-x-auto bg-panel border rounded h-full w-full md:w-[70%]">
                <div class="flex flex-row justify-between w-full p-2 mb-2 rounded border-y">
                    <h2 class="text-xl font-semibold leading-tight text-ink ">Add User</h2>
                    <form wire:submit.prevent="createUser">
                        <div class="flex flex-col">
                            <div class="flex flex-row justify-between">
                                <label class="block text-sm font-medium text-ink ">Name</label>
                                <input class="px-2 py-1 ml-1  border rounded" type="text" placeholder="Name..." wire:model="userForm.name">
                            </div>
                            <div class="flex flex-row justify-between">
                                <label class="block text-sm font-medium text-ink ">Email</label>
                                <input class="px-2 py-1 ml-1  border rounded" type="text" placeholder="Email..." wire:model="userForm.email">
                            </div>
                            <div class="flex flex-row justify-between">
                                <label class="block text-sm font-medium text-ink ">Password</label>
                                <input class="px-2 py-1 ml-1  border rounded" type="password" placeholder="Password..." wire:model="userForm.password">
                             </div>
                            <button class="p-1 bg-accent text-on-accent border border-accent rounded">Create</button>
                        </div>
                    </form>
                </div>


                <div class="flex flex-col justify-between w-full p-2 mb-2 space-y-2 border-b rounded">
                    <h2 class="text-xl font-semibold leading-tight text-ink ">Users</h2>

                    <table class="min-w-full divide-y divide-line ">
                        <thead class="bg-bar ">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                                    Name
                                </th>
                                <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                                    Email
                                </th>
                                <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                                    Images
                                </th>
                                <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                                    Registered
                                </th>
                                <th scope="col" class="px-6 py-3 text-xs font-bold text-left text-ink-muted uppercase ">
                                    Last Login
                                </th>
                            </tr>
                        </thead>
                        @foreach ($users as $user)
                            <tbody class="bg-panel divide-y divide-line ">
                            <tr class="hover:bg-control-hover ">
                                <td class="px-6 py-4 text-sm font-medium text-ink  whitespace-nowrap">
                                    {{ $user->name }}
                                </td>
                                <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                                    {{ $user->email }}
                                </td>
                                <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                                    {{ $user->images_count }}
                                </td>
                                <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                                    {{ $user->created_at->diffForHumans() }}
                                </td>
                                <td class="px-6 py-4 text-sm text-ink  whitespace-nowrap">
                                    {{ $user->lastLogin() }}
                                </td>
                            </tr>
                            </tbody>
                        @endforeach
                    </table>
                </div>
                <div class="mt-2">{{ $users->links('pagination.pages') }}</div>
            </div>
        </div>
    </div>
</div>
