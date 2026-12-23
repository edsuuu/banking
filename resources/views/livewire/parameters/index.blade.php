<div class="max-w-5xl">
    <x-bank.header title="Parâmetros">Os números que o banco usa nas contas, de onde vieram e quando foram conferidos.</x-bank.header>

    @foreach($groups as $group)
        <section class="mb-10" aria-labelledby="group-{{ $loop->index }}">
            <h2 id="group-{{ $loop->index }}" class="mb-3 text-lg font-bold">{{ $group['title'] }}</h2>
            <dl class="sheet divide-y divide-rule">
                @foreach($group['items'] as $item)
                    <div class="grid gap-x-8 gap-y-1 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_14rem]">
                        <dt>{{ $item['label'] }}</dt>
                        <dd class="figure font-semibold sm:row-span-2 sm:text-right">{{ $item['value'] }}</dd>
                        <dd class="text-sm text-ink-soft">
                            @if($item['url'])
                                <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" class="text-action underline underline-offset-4">{{ $item['source'] }}<span class="sr-only"> (abre em outra aba)</span></a>,
                            @else
                                {{ $item['source'] }},
                            @endif
                            conferido em <span class="figure">{{ $item['checkedAt'] }}</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach
</div>
