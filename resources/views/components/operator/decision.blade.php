@props(['row', 'approve', 'approveLabel', 'rejectLabel'])

@if($row['isOwn'])
    <x-bank.notice tone="warn" class="self-start">Você faz parte deste caso. Quem decide é outro operador.</x-bank.notice>
@elseif(! $row['isPending'])
    <x-bank.notice tone="error" class="self-start">{{ $errors->first('note') ?: 'Este caso já foi decidido.' }}</x-bank.notice>
@else
    <div class="space-y-4">
        <x-bank.textarea name="note" label="Motivo da decisão" hint="De 10 a 500 caracteres. A pessoa não lê; fica na trilha de auditoria." maxlength="500" />
        <div class="flex flex-wrap gap-2">
            <x-bank.button wire:click="{{ $approve }}" class="max-sm:w-full" :target="$approve" loading="Decidindo...">{{ $approveLabel }}</x-bank.button>
            <x-bank.button variant="secondary" wire:click="reject" class="max-sm:w-full" target="reject" loading="Decidindo...">{{ $rejectLabel }}</x-bank.button>
        </div>
    </div>
@endif
