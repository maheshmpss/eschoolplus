<div class="w-full max-w-sm">
    <x-ui.card title="Sign in">
        <form wire:submit="authenticate" class="space-y-4">
            <div>
                <label for="credential" class="block text-sm font-medium text-ink">Email or username</label>
                <input wire:model="credential" id="credential" type="text" autocomplete="username" required autofocus
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
                @error('credential') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-ink">Password</label>
                <input wire:model="password" id="password" type="password" autocomplete="current-password" required
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
                @error('password') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-ink-muted">
                <input wire:model="remember" type="checkbox" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                Remember me
            </label>

            <button type="submit"
                class="w-full rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2">
                <span wire:loading.remove wire:target="authenticate">Sign in</span>
                <span wire:loading wire:target="authenticate">Signing in…</span>
            </button>
        </form>
    </x-ui.card>
</div>
