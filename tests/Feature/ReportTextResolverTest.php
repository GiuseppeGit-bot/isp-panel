<?php

namespace Tests\Feature;

use App\Models\ReportMessageTemplate;
use App\Support\ReportTextResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTextResolverTest extends TestCase
{
    use RefreshDatabase;

    private function resolver(): ReportTextResolver
    {
        return app(ReportTextResolver::class);
    }

    public function test_falls_back_to_the_default_text_when_nothing_is_customized(): void
    {
        $text = $this->resolver()->resolve('executive_summary.general_status', ['total' => 28, 'communicating' => 22]);

        $this->assertStringContainsString('28 postazioni', $text);
        $this->assertStringContainsString('22 hanno fornito', $text);
    }

    public function test_a_customized_template_in_the_database_overrides_the_default(): void
    {
        ReportMessageTemplate::query()->create([
            'key' => 'executive_summary.general_status',
            'locale' => 'it',
            'content' => 'Monitorati {total} PC, di cui {communicating} correttamente.',
        ]);

        $text = $this->resolver()->resolve('executive_summary.general_status', ['total' => 28, 'communicating' => 22]);

        $this->assertSame('Monitorati 28 PC, di cui 22 correttamente.', $text);
    }

    public function test_a_customization_for_one_locale_does_not_affect_another(): void
    {
        ReportMessageTemplate::query()->create([
            'key' => 'header.subtitle',
            'locale' => 'en',
            'content' => 'Executive Report',
        ]);

        $italian = $this->resolver()->resolve('header.subtitle', [], 'it');
        $english = $this->resolver()->resolve('header.subtitle', [], 'en');

        $this->assertSame('Report Direzionale', $italian);
        $this->assertSame('Executive Report', $english);
    }

    public function test_an_unknown_key_without_a_default_returns_the_key_itself_instead_of_crashing(): void
    {
        $text = $this->resolver()->resolve('chiave.mai.definita');

        $this->assertSame('chiave.mai.definita', $text);
    }
}
