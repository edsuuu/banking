<div class="max-w-4xl">
    <x-bank.header title="Meus limites">Quanto pode sair por Pix. Reduzir vale na hora, aumentar espera 24 horas.</x-bank.header>

    <section aria-labelledby="people-title">
        <h2 id="people-title" class="text-lg font-bold">Pix para pessoas</h2>
        <div class="mt-4" role="img" aria-label="Noite das {{ $nightStart }}h às {{ $nightEnd }}h, dia das {{ $nightEnd }}h às {{ $nightStart }}h. Agora são {{ $hour }}h.">
            <div class="grid h-9 grid-cols-24 overflow-hidden rounded-field border border-ink">
                @foreach(range(0, 23) as $slot)
                    <span @class([
                        'border-l border-rule first:border-l-0',
                        'bg-sim' => $slot === $hour,
                        'bg-ink' => $slot !== $hour && ($slot >= $nightStart || $slot < $nightEnd),
                        'bg-paper-raised' => $slot !== $hour && $slot < $nightStart && $slot >= $nightEnd,
                    ])></span>
                @endforeach
            </div>
            <div class="figure mt-1 grid grid-cols-24 text-sm text-ink-soft" aria-hidden="true">
                <span class="col-span-6">0h</span><span class="col-span-14">{{ $nightEnd }}h</span><span class="col-span-4">{{ $nightStart }}h</span>
            </div>
        </div>
        <div class="mt-6 grid gap-6 md:grid-cols-2">
            @include('livewire.pix.limit', ['row' => $dayRow, 'title' => "De dia, das {$nightEnd}h às {$nightStart}h", 'label' => 'Novo limite de dia, em reais', 'isNow' => ! $isNight])
            @include('livewire.pix.limit', ['row' => $nightRow, 'title' => "À noite, das {$nightStart}h às {$nightEnd}h", 'label' => 'Novo limite da noite, em reais', 'isNow' => $isNight])
        </div>
        <p class="mt-4 text-sm text-ink-soft">A noite é um período só: o que sai antes da meia-noite conta até as {{ $nightEnd }}h. Transferência entre pessoas à noite segue o mesmo limite, com contagem à parte.</p>
    </section>

    <section aria-labelledby="business-title" class="mt-12">
        <h2 id="business-title" class="mb-4 text-lg font-bold">Pix para empresas</h2>
        <div class="grid gap-6 md:grid-cols-2">
            @include('livewire.pix.limit', ['row' => $businessRow, 'title' => 'Por dia, a qualquer hora', 'label' => 'Novo limite para empresas, em reais', 'isNow' => false])
        </div>
    </section>
</div>
