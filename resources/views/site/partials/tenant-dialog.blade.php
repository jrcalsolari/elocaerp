<dialog data-tenant-dialog data-suffix="{{ $tenantDomainSuffix }}" aria-labelledby="tenant-dialog-title" class="tenant-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-3xl border border-slate-900/10 dark:border-white/10 bg-white dark:bg-[#0a1124] p-0 text-slate-800 dark:text-slate-200 shadow-[0_40px_120px_-20px_rgba(0,0,0,0.9)]">
    <form class="relative p-8" novalidate>
        <button type="button" data-close-tenant class="absolute right-4 top-4 flex h-9 w-9 items-center justify-center rounded-full text-slate-600 dark:text-slate-400 transition hover:bg-slate-900/[0.05] dark:hover:bg-white/5 hover:text-slate-900 dark:hover:text-white">
            <span class="sr-only">Fechar</span>
            @include('site.partials.icon', ['name' => 'x', 'class' => 'h-4 w-4'])
        </button>

        <span class="icon-tile">@include('site.partials.icon', ['name' => 'building'])</span>
        <h2 id="tenant-dialog-title" class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Entrar na minha empresa</h2>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">Informe o identificador da sua empresa. Ele é o início do endereço de acesso.</p>

        <button type="button" data-tenant-last hidden class="mt-6 flex w-full items-center justify-between rounded-2xl border border-sky-400/25 bg-sky-400/[0.06] px-4 py-3 text-left text-sm transition hover:bg-sky-400/[0.1]">
            <span>
                <span class="block text-[11px] uppercase tracking-wider text-sky-600 dark:text-sky-300/80">Continuar em</span>
                <span data-tenant-last-name class="font-medium text-slate-900 dark:text-white"></span>
            </span>
            @include('site.partials.icon', ['name' => 'arrow-right', 'class' => 'h-4 w-4 text-sky-300'])
        </button>

        <label for="tenant-slug" class="mt-6 block text-sm font-medium text-slate-700 dark:text-slate-300">Endereço da empresa</label>
        <div class="mt-1.5 flex items-center rounded-xl border border-slate-900/10 dark:border-white/10 bg-slate-900/[0.04] dark:bg-white/[0.04] pr-4 focus-within:border-sky-500/60 dark:focus-within:border-sky-400/60 focus-within:ring-2 focus-within:ring-sky-400/25">
            <input id="tenant-slug" name="tenant" type="text" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="suaempresa" class="min-w-0 flex-1 border-0 bg-transparent px-4 py-3 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-600 focus:outline-none focus:ring-0">
            <span class="shrink-0 text-sm text-slate-500">.{{ $tenantDomainSuffix }}</span>
        </div>
        <p data-tenant-error hidden class="mt-2 text-xs text-rose-600 dark:text-rose-300">Use apenas letras minúsculas, números e hífen.</p>

        <button type="submit" class="btn-primary mt-6 w-full">
            Continuar para o login
            @include('site.partials.icon', ['name' => 'arrow-right', 'class' => 'h-4 w-4'])
        </button>
        <p class="mt-5 text-center text-xs text-slate-500">Ainda não é cliente? <a href="{{ route('home') }}#contato" data-close-tenant class="font-medium text-sky-600 dark:text-sky-300 hover:text-sky-800 dark:hover:text-sky-200">Agende uma demonstração</a></p>
    </form>
</dialog>
