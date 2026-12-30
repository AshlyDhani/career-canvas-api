{{--
    Sign in / create account. One copy per page, in the layout. Open it from
    anywhere with $dispatch('open-account', { reason, mode, role }).
--}}
@php $input = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-sm outline-none transition-colors focus:border-brand disabled:opacity-60'; @endphp
<div x-data="accountDialog" x-show="open" x-cloak @open-account.window="show($event.detail || {})" @keydown.escape.window="close()"
     class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-ink/60 p-4 backdrop-blur-sm" @click.self="close()">
    <div role="dialog" aria-modal="true" aria-labelledby="account-dialog-title"
         class="animate-fade-up w-full max-w-md rounded-2xl border border-border/70 bg-card p-7 shadow-2xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <span x-show="reason" class="inline-flex items-center gap-2 rounded-full bg-brand-soft px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand">
                    <x-icon name="lock" class="size-3" /> <span x-text="reason"></span>
                </span>
                <h2 id="account-dialog-title" class="font-display text-2xl font-semibold tracking-tight text-foreground" :class="reason && 'mt-4'"
                    x-text="isSignup ? 'Create your free account' : 'Sign in to continue'">Sign in to continue</h2>
            </div>
            <button type="button" @click="close()" aria-label="Close"
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-surface hover:text-foreground">
                <x-icon name="x" />
            </button>
        </div>

        <p class="mt-3 text-sm leading-relaxed text-muted-foreground"
           x-text="isSignup ? 'An account is free and takes a minute. Job seekers apply and register a CV with it; employers post vacancies and manage applicants.' : 'Sign in with the email and password you registered with.'"></p>

        <form @submit.prevent="submit" class="mt-5 space-y-3">
            <template x-if="isSignup">
                <div class="space-y-3">
                    <fieldset class="flex gap-2" :disabled="pending">
                        <legend class="sr-only">Account type</legend>
                        <template x-for="option in [{ value: 'candidate', label: 'I\'m job hunting' }, { value: 'employer', label: 'I\'m hiring' }]" :key="option.value">
                            <label class="relative flex-1 cursor-pointer rounded-xl border px-3 py-2.5 text-center text-xs font-semibold transition-colors"
                                   :class="role === option.value ? 'border-brand bg-brand-soft text-brand' : 'border-border text-muted-foreground hover:border-brand/40'">
                                <input type="radio" name="account-role" :value="option.value" x-model="role" class="sr-only">
                                <span x-text="option.label"></span>
                            </label>
                        </template>
                    </fieldset>
                    <div>
                        <label for="account-name" class="sr-only">Full name</label>
                        <input id="account-name" required :disabled="pending" x-model="name" autocomplete="name"
                               :placeholder="role === 'employer' ? 'Your name' : 'Full name'" class="{{ $input }}">
                        <p x-show="fields.name" x-text="fields.name?.[0]" class="mt-1.5 text-xs text-destructive"></p>
                    </div>
                </div>
            </template>

            <div>
                <label for="account-email" class="sr-only">Email</label>
                <input id="account-email" x-ref="first" type="email" required :disabled="pending" x-model="email" autocomplete="email"
                       :placeholder="isSignup && role === 'employer' ? 'Work email' : 'Email'" class="{{ $input }}">
                <p x-show="fields.email" x-text="fields.email?.[0]" class="mt-1.5 text-xs text-destructive"></p>
            </div>

            <div>
                <label for="account-password" class="sr-only">Password</label>
                <input id="account-password" type="password" required :disabled="pending" x-model="password" :minlength="isSignup ? 8 : null"
                       :autocomplete="isSignup ? 'new-password' : 'current-password'"
                       :placeholder="isSignup ? 'Create a password (8+ characters)' : 'Password'" class="{{ $input }}">
                <p x-show="fields.password" x-text="fields.password?.[0]" class="mt-1.5 text-xs text-destructive"></p>
            </div>

            <template x-if="isSignup">
                <div>
                    <label for="account-password-confirm" class="sr-only">Confirm password</label>
                    <input id="account-password-confirm" type="password" required minlength="8" :disabled="pending" x-model="passwordConfirmation"
                           autocomplete="new-password" placeholder="Confirm password" class="{{ $input }}">
                </div>
            </template>

            <p x-show="error" x-text="error" role="alert" class="rounded-xl bg-destructive/10 px-4 py-3 text-sm text-destructive"></p>

            <button type="submit" :disabled="pending"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3.5 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-70">
                <span x-show="pending"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                <span x-text="pending ? (isSignup ? 'Creating account...' : 'Signing in...') : (isSignup ? 'Create account' : 'Sign in')">Sign in</span>
                <span x-show="!pending"><x-icon name="arrow-right" /></span>
            </button>
        </form>

        <p class="mt-5 text-center text-sm text-muted-foreground">
            <span x-text="isSignup ? 'Already have an account?' : 'New here?'">New here?</span>
            <button type="button" @click="switchMode()" class="font-semibold text-brand underline-offset-4 hover:underline"
                    x-text="isSignup ? 'Sign in' : 'Create a free account'">Create a free account</button>
        </p>
    </div>
</div>
