@php
    $segmentList = ['Locação de equipamentos', 'Andaimes e formas', 'Máquinas e geradores', 'Containers e módulos', 'Eventos e estruturas', 'Climatização e PMOC', 'Assistência técnica', 'Ferramentas', 'Comércio e distribuição', 'Serviços em campo'];
@endphp
<section class="relative border-y border-slate-900/[0.07] bg-white dark:border-white/[0.06] dark:bg-white/[0.015] py-8" aria-label="Segmentos atendidos">
    <p class="site-container mb-5 text-center text-xs font-semibold uppercase tracking-[0.22em] text-slate-500">Feito para operações que alugam, vendem e atendem</p>
    <div class="marquee overflow-hidden">
        <div class="marquee-track">
            @foreach ([1, 2] as $copy)
                <ul class="flex shrink-0 items-center" @if ($copy === 2) aria-hidden="true" @endif>
                    @foreach ($segmentList as $segment)
                        <li class="flex items-center gap-8 px-4 text-lg font-medium tracking-tight text-slate-600 dark:text-slate-400 sm:text-xl">
                            {{ $segment }}
                            <span class="h-1.5 w-1.5 rounded-full bg-gradient-to-br from-sky-400 to-violet-400 opacity-70"></span>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </div>
</section>
