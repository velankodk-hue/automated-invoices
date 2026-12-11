<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <p class="max-w-2xl text-base text-text-secondary">{{ __('Tick what each role may do. Super admin can do everything and cannot be changed. You can only grant permissions you have yourself.') }}</p>
        <x-ui.button variant="secondary" icon="plus" class="ml-auto" wire:click="openCreate">{{ __('New role') }}</x-ui.button>
    </div>

    @error('permissions')
        <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
    @enderror
    @error('role')
        <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
    @enderror

    <form wire:submit="save" class="flex flex-col gap-4">
        <x-ui.table :columns="$this->roles->count() + 1" :label="__('Permissions per role')" min-width="min-w-175" max-height="max-h-none">
            <x-slot:head>
                <x-ui.table.th>{{ __('Permission') }}</x-ui.table.th>
                @foreach ($this->roles as $role)
                    <x-ui.table.th wire:key="role-head-{{ $role->id }}" class="text-center">
                        <span class="inline-flex items-center gap-1.5">
                            @if ($role->name === $superAdmin)
                                @svg('heroicon-m-lock-closed', 'size-3.5', ['aria-hidden' => 'true'])
                            @endif
                            {{ \App\Enums\Role::labelFor($role->name) }}
                            <span class="font-normal normal-case tracking-normal">({{ $role->users_count }})</span>
                            @if (! \App\Enums\Role::tryFrom($role->name) && $role->users_count === 0)
                                <x-ui.icon-button icon="trash" size="sm" variant="ghost" :label="__('Delete role :name', ['name' => $role->name])" wire:click="confirmDelete('{{ $role->name }}')" />
                            @endif
                        </span>
                    </x-ui.table.th>
                @endforeach
            </x-slot:head>

            @foreach ($groups as $group)
                <tr wire:key="group-{{ $group->value }}" class="bg-surface-muted">
                    <th scope="colgroup" colspan="{{ $this->roles->count() + 1 }}" class="px-4 py-2 text-left text-xs font-semibold tracking-label text-text-muted uppercase">{{ $group->label() }}</th>
                </tr>
                @foreach ($group->permissions() as $permission)
                    <x-ui.table.tr wire:key="perm-{{ $permission->value }}">
                        <x-ui.table.td header>
                            <span class="block font-medium text-text">{{ $permission->label() }}</span>
                            <span class="block font-mono text-xs text-text-muted">{{ $permission->value }}</span>
                        </x-ui.table.td>
                        @foreach ($this->roles as $role)
                            <x-ui.table.td wire:key="cell-{{ $role->id }}-{{ $permission->value }}" class="text-center">
                                @if ($role->name === $superAdmin)
                                    <x-ui.checkbox checked disabled :aria-label="__(':permission for :role', ['permission' => $permission->label(), 'role' => \App\Enums\Role::labelFor($role->name)])" />
                                @else
                                    <x-ui.checkbox
                                        wire:model="matrix.{{ $role->name }}"
                                        value="{{ $permission->value }}"
                                        :aria-label="__(':permission for :role', ['permission' => $permission->label(), 'role' => \App\Enums\Role::labelFor($role->name)])"
                                    />
                                @endif
                            </x-ui.table.td>
                        @endforeach
                    </x-ui.table.tr>
                @endforeach
            @endforeach
        </x-ui.table>

        <div class="flex gap-3">
            <x-ui.button type="submit" target="save">{{ __('Save permissions') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="discard">{{ __('Discard changes') }}</x-ui.button>
        </div>
    </form>

    <x-ui.modal wire:model="showCreate" :title="__('New role')">
        <form id="create-role-form" wire:submit="createRole" class="flex flex-col gap-4">
            <x-ui.field :label="__('Role name')" for="new-role-name" name="name" :hint="__('Lower case with dashes, e.g. bookkeeper.')" required>
                <x-ui.input id="new-role-name" wire:model="newRoleName" autocomplete="off" required :invalid="$errors->has('name')" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showCreate', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="create-role-form" target="createRole">{{ __('Create role') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showDelete" :title="__('Delete role?')">
        <p class="text-base text-text-secondary">{{ __('The role :name will be deleted. Nobody holds it.', ['name' => $roleToDelete]) }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showDelete', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="deleteRole">{{ __('Delete role') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
