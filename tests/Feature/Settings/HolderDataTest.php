<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Business\Index as BusinessSettings;
use App\Livewire\Settings\Profile\Index as ProfileSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class HolderDataTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    public function test_the_phone_of_another_person_is_refused_whatever_the_spelling(): void
    {
        $this->holder('Ana Prado', phone: '(11) 98888-7777');
        $bruno = $this->holder('Bruno Dias', phone: '(11) 97777-0002');
        $screen = Livewire::actingAs($bruno)->test(ProfileSettings::class);

        foreach (['(11) 98888-7777', '(11)98888-7777', '11988887777'] as $phone) {
            $screen->set('phone', $phone)->call('save')->assertHasErrors(['phone' => 'unique']);
        }

        $screen->set('phone', '11966665555')->call('save')->assertHasNoErrors();
        $this->assertSame('(11) 96666-5555', $bruno->fresh()?->phone);

        $screen->set('phone', '')->call('save')->assertHasNoErrors();
        $this->assertNull($bruno->fresh()?->phone);
    }

    public function test_the_company_of_another_person_is_refused_whatever_the_spelling(): void
    {
        $this->holder('Ana Prado')->business?->update(['tax_id' => '12.345.678/0001-95']);
        $bruno = $this->holder('Bruno Dias');
        $screen = Livewire::actingAs($bruno)->test(BusinessSettings::class)
            ->set('legal_name', 'Padaria Boa Massa LTDA')->set('trading_name', 'Boa Massa')
            ->set('zip_code', '01310-100')->set('street', 'Avenida Paulista')->set('number', '1000')
            ->set('neighborhood', 'Bela Vista')->set('city', 'São Paulo')->set('state', 'SP');

        foreach (['12.345.678/0001-95', '12345678000195'] as $taxId) {
            $screen->set('tax_id', $taxId)->call('save')->assertHasErrors(['tax_id' => 'unique']);
        }

        $screen->set('tax_id', '11222333000181')->call('save')->assertHasNoErrors();
        $this->assertSame('11.222.333/0001-81', $bruno->business?->refresh()->tax_id);

        $screen->call('save')->assertHasNoErrors();
    }
}
