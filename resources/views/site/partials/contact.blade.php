<section id="contato" class="relative overflow-hidden py-28 sm:py-36">
    <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <div class="absolute left-1/2 top-0 h-[40rem] w-[70rem] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(31,111,255,0.22),transparent)]"></div>
    </div>

    <div class="site-container grid gap-14 lg:grid-cols-2 lg:items-start">
        <div data-reveal class="lg:sticky lg:top-32">
            <p class="eyebrow">Demonstração</p>
            <h2 class="section-title mt-6">Veja os agentes trabalhando <span class="font-serif-accent text-gradient-ai">com os seus processos.</span></h2>
            <p class="section-lead">Em uma conversa de 30 minutos mostramos o Gestão Hub aplicado à rotina da sua empresa — do orçamento à nota, com a IA operando ao vivo.</p>

            <ul class="mt-10 space-y-4 text-slate-700 dark:text-slate-300">
                @foreach (['Demonstração guiada pelo seu cenário', 'Ambiente de testes com dados de exemplo', 'Plano de implantação por módulos'] as $item)
                    <li class="flex items-center gap-3">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-sky-400/10 text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-3.5 w-3.5', 'stroke' => 2.4])</span>
                        {{ $item }}
                    </li>
                @endforeach
            </ul>

            @if ($whatsapp)
                <a href="https://wa.me/{{ preg_replace('/\D/', '', $whatsapp) }}" target="_blank" rel="noopener" class="btn-ghost mt-10">
                    @include('site.partials.icon', ['name' => 'message', 'class' => 'h-4 w-4'])
                    Prefiro conversar pelo WhatsApp
                </a>
            @endif
        </div>

        <div data-reveal style="--delay: 120ms" class="glass hairline-top rounded-3xl p-7 sm:p-10">
            @if (session('site_contact_sent'))
                <div class="flex flex-col items-center py-16 text-center" role="status">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-emerald-400/15 text-emerald-600 dark:text-emerald-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-7 w-7', 'stroke' => 2.2])</span>
                    <h3 class="mt-6 text-2xl font-semibold text-slate-900 dark:text-white">Recebemos seu contato!</h3>
                    <p class="mt-3 max-w-sm text-slate-600 dark:text-slate-400">Um especialista vai falar com você em breve para agendar a demonstração.</p>
                </div>
            @else
                <form method="POST" action="{{ route('site.contact') }}" class="grid gap-5 sm:grid-cols-2" novalidate>
                    @csrf
                    <div class="hidden" aria-hidden="true">
                        <label for="website">Site</label>
                        <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    @php
                        $fields = [
                            ['name', 'Nome', 'text', 'name', true, 'sm:col-span-1'],
                            ['email', 'E-mail corporativo', 'email', 'email', true, 'sm:col-span-1'],
                            ['phone', 'Telefone / WhatsApp', 'tel', 'tel', false, 'sm:col-span-1'],
                            ['company', 'Empresa', 'text', 'organization', false, 'sm:col-span-1'],
                        ];
                    @endphp

                    @foreach ($fields as [$field, $label, $type, $autocomplete, $required, $span])
                        <div class="{{ $span }}">
                            <label for="contact-{{ $field }}" class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ $label }}@if ($required)<span class="text-sky-600 dark:text-sky-300"> *</span>@endif</label>
                            <input id="contact-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" autocomplete="{{ $autocomplete }}" @if ($required) required @endif
                                @error($field) aria-invalid="true" aria-describedby="contact-{{ $field }}-error" @enderror
                                class="site-field @error($field) !border-rose-400/60 @enderror">
                            @error($field)
                                <p id="contact-{{ $field }}-error" class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach

                    <div class="sm:col-span-2">
                        <label for="contact-segment" class="text-sm font-medium text-slate-700 dark:text-slate-300">Segmento</label>
                        <select id="contact-segment" name="segment" class="site-field">
                            <option value="">Selecione</option>
                            @foreach ($segments as $value => $label)
                                <option value="{{ $value }}" @selected(old('segment') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('segment')
                            <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="contact-message" class="text-sm font-medium text-slate-700 dark:text-slate-300">Como podemos ajudar?</label>
                        <textarea id="contact-message" name="message" rows="4" class="site-field resize-none" placeholder="Conte um pouco sobre a sua operação">{{ old('message') }}</textarea>
                        @error('message')
                            <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <button type="submit" class="btn-primary w-full !py-3.5 text-[15px]">
                            Quero minha demonstração
                            @include('site.partials.icon', ['name' => 'arrow-right', 'class' => 'h-4 w-4'])
                        </button>
                        <p class="mt-4 text-center text-xs text-slate-500">Usamos seus dados apenas para retornar este contato. Veja a <a href="{{ route('site.privacy') }}" class="underline decoration-dotted underline-offset-2 hover:text-slate-700 dark:hover:text-slate-300">Política de Privacidade</a>.</p>
                    </div>
                </form>
            @endif
        </div>
    </div>
</section>
