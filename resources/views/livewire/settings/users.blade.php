<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <x-ui.search :label="__('Search users')" :placeholder="__('Name or email')" model="search" />

        <div class="w-48">
            <x-ui.select wire:model.live="roleFilter" :options="$this->roles" :placeholder="__('All roles')" :aria-label="__('Role')" />
        </div>

        <x-ui.filter-pills :label="__('Status')">
            @foreach ($statuses as $key => $label)
                <x-ui.filter-pill wire:key="status-{{ $key }}" wire:click="$set('statusFilter', '{{ $key }}')" :selected="$statusFilter === $key">{{ __($label) }}</x-ui.filter-pill>
            @endforeach
        </x-ui.filter-pills>

        <x-ui.button icon="user-plus" class="ml-auto" wire:click="openInvite">{{ __('Invite user') }}</x-ui.button>
    </div>

    <x-ui.table :columns="6" :rows="$this->users->count()" :label="__('Users')" min-width="min-w-200" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Email') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Role') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Two-factor') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Last login') }}</x-ui.table.th>
        </x-slot:head>

        @foreach ($this->users as $user)
            <x-ui.table.tr wire:key="user-{{ $user->id }}">
                <x-ui.table.td header>
                    <button type="button" wire:click="openUser({{ $user->id }})" class="flex items-center gap-2.5 text-left font-medium text-text hover:text-accent">
                        <x-ui.avatar :initials="$user->initials()" />
                        <span>{{ $user->name }}</span>
                    </button>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $user->email }}</x-ui.table.td>
                <x-ui.table.td>{{ $user->roleLabel() }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.status-pill :status="$user->hasTwoFactorEnabled() ? 'done' : 'neutral'">{{ $user->hasTwoFactorEnabled() ? __('On') : __('Off') }}</x-ui.status-pill>
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.status-pill :status="$user->is_active ? 'done' : 'neutral'">{{ $user->is_active ? __('Active') : __('Deactivated') }}</x-ui.status-pill>
                </x-ui.table.td>
                <x-ui.table.td muted>
                    @if ($user->last_login_at)
                        <x-ui.datetime :value="$user->last_login_at" />
                    @else
                        {{ __('Never') }}
                    @endif
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="users" :title="__('No users match')">{{ __('Try another search or filter.') }}</x-ui.empty-state>
        </x-slot:empty>
    </x-ui.table>

    {{-- Invite --}}
    <x-ui.modal wire:model="showInvite" :title="__('Invite user')">
        <form id="invite-form" wire:submit="invite" class="flex flex-col gap-4">
            <p class="text-base text-text-secondary">{{ __('They get an email with a link to choose their password. The link works for 7 days.') }}</p>
            <x-ui.field :label="__('Name')" for="invite-name" name="name" required>
                <x-ui.input id="invite-name" wire:model="inviteName" autocomplete="off" required :invalid="$errors->has('name')" />
            </x-ui.field>
            <x-ui.field :label="__('Email')" for="invite-email" name="email" required>
                <x-ui.input id="invite-email" type="email" wire:model="inviteEmail" autocomplete="off" required :invalid="$errors->has('email')" />
            </x-ui.field>
            <div class="grid grid-cols-2 gap-4">
                <x-ui.field :label="__('Role')" for="invite-role" name="role" required>
                    <x-ui.select id="invite-role" wire:model="inviteRole" :options="$this->assignableRoles" :invalid="$errors->has('role')" />
                </x-ui.field>
                <x-ui.field :label="__('Language')" for="invite-locale" name="locale" :hint="__('Used for the invitation email and the app.')">
                    <x-ui.select id="invite-locale" wire:model="inviteLocale" :options="$locales" :invalid="$errors->has('locale')" />
                </x-ui.field>
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showInvite', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="invite-form" target="invite" icon="paper-airplane">{{ __('Send invitation') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- User detail --}}
    @php($selected = $this->selectedUser)
    <x-ui.bottom-sheet wire:model="showSheet" :title="$selected?->name ?? __('User')" name="user-sheet">
        @if ($selected)
            <x-slot:meta>
                <x-ui.status-pill :status="$selected->is_active ? 'done' : 'neutral'" size="md">{{ $selected->is_active ? __('Active') : __('Deactivated') }}</x-ui.status-pill>
                <span class="text-text-secondary">{{ $selected->email }} · {{ $selected->roleLabel() }}</span>
            </x-slot:meta>

            <x-slot:actions>
                @if ($canManageSelected)
                @if ($selected->last_login_at === null && $selected->is_active)
                    <x-ui.button variant="secondary" icon="paper-airplane" wire:click="resendInvitation">{{ __('Resend invite') }}</x-ui.button>
                @endif
                @if ($selected->hasTwoFactorEnabled())
                    <x-ui.button variant="secondary" icon="key" wire:click="askResetTwoFactor">{{ __('Reset two-factor') }}</x-ui.button>
                @endif
                @if ($selected->is_active)
                    @unless ($selected->is($actor))
                        <x-ui.button variant="danger" icon="no-symbol" wire:click="$set('confirmDeactivate', true)">{{ __('Deactivate') }}</x-ui.button>
                    @endunless
                @else
                    <x-ui.button icon="arrow-uturn-left" wire:click="reactivate">{{ __('Reactivate') }}</x-ui.button>
                @endif
                @endif
            </x-slot:actions>

            <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                <div class="flex flex-col gap-5">
                    @error('user')
                        <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
                    @enderror

                    <x-ui.card>
                        <x-ui.section-heading>{{ __('Access') }}</x-ui.section-heading>
                        @if ($canManageSelected)
                            <form wire:submit="changeRole" class="mt-3 flex items-end gap-3">
                                <x-ui.field :label="__('Role')" for="sheet-role" name="role" class="flex-1">
                                    <x-ui.select id="sheet-role" wire:model="sheetRole" :options="$this->assignableRoles" :invalid="$errors->has('role')" />
                                </x-ui.field>
                                <x-ui.button type="submit" variant="secondary" target="changeRole">{{ __('Change role') }}</x-ui.button>
                            </form>
                        @else
                            <p class="mt-3 text-sm text-text-secondary">{{ __("Your role doesn't allow changing this user.") }}</p>
                        @endif
                        <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                            <dt class="text-text-muted">{{ __('Two-factor') }}</dt>
                            <dd>{{ $selected->hasTwoFactorEnabled() ? __('On') : __('Off') }}</dd>
                            <dt class="text-text-muted">{{ __('Language') }}</dt>
                            <dd>{{ $selected->locale->label() }}</dd>
                            <dt class="text-text-muted">{{ __('Last login') }}</dt>
                            <dd>
                                @if ($selected->last_login_at)
                                    <x-ui.datetime :value="$selected->last_login_at" />
                                @else
                                    {{ __('Never') }}
                                @endif
                            </dd>
                            <dt class="text-text-muted">{{ __('Created') }}</dt>
                            <dd><x-ui.datetime :value="$selected->created_at" /></dd>
                        </dl>
                    </x-ui.card>
                </div>

                <x-ui.card>
                    <x-ui.section-heading>{{ __('Recent activity') }}</x-ui.section-heading>
                    <ol class="mt-3 flex flex-col divide-y divide-border">
                        @forelse ($this->activity as $entry)
                            <li wire:key="activity-{{ $entry->id }}" class="flex items-baseline justify-between gap-4 py-2 text-sm">
                                <span>
                                    <span class="font-medium text-text">{{ \App\Enums\AuditEvent::tryFrom((string) $entry->event)?->label() ?? $entry->description }}</span>
                                    @if ($entry->causer instanceof \App\Models\User && ! $entry->causer->is($selected))
                                        <span class="text-text-muted">· {{ __('by :name', ['name' => $entry->causer->name]) }}</span>
                                    @endif
                                    @if ($entry->properties?->get('ip'))
                                        <span class="text-text-muted">· {{ $entry->properties->get('ip') }}</span>
                                    @endif
                                </span>
                                <x-ui.datetime :value="$entry->created_at" class="shrink-0 text-text-muted" />
                            </li>
                        @empty
                            <li class="py-2 text-sm text-text-muted">{{ __('No activity yet.') }}</li>
                        @endforelse
                    </ol>
                </x-ui.card>
            </div>
        @endif
    </x-ui.bottom-sheet>

    <x-ui.modal wire:model="confirmDeactivate" :title="__('Deactivate user?')">
        <p class="text-base text-text-secondary">{{ __(':name is signed out at once and can no longer log in. You can reactivate them later.', ['name' => $selected?->name]) }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('confirmDeactivate', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="deactivate">{{ __('Deactivate') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="confirmResetTwoFactor" :title="__('Reset two-factor?')">
        <p class="text-base text-text-secondary">{{ __(':name has to set up two-factor again at their next login. Their recovery codes stop working.', ['name' => $selected?->name]) }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('confirmResetTwoFactor', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="resetTwoFactor">{{ __('Reset two-factor') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.password-confirmation id="users-password-confirmation" />
</div>
