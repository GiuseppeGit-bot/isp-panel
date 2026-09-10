<?php

namespace Tests\Feature;

use App\Support\ReportHtmlSanitizer;
use Tests\TestCase;

class ReportHtmlSanitizerTest extends TestCase
{
    private function sanitizer(): ReportHtmlSanitizer
    {
        return app(ReportHtmlSanitizer::class);
    }

    public function test_keeps_the_safe_rating_classes(): void
    {
        $safeClasses = [
            'rating-ok', 'rating-medium', 'rating-critical', 'rating-unknown',
            'status-square-1', 'status-square-2', 'status-square-3', 'status-square-4', 'status-square-5',
            'password-expiry-critical', 'password-expiry-warning', 'password-expiry-caution', 'password-expiry-ok',
            'status-description',
            'metric-ok', 'metric-medium', 'metric-critical', 'metric-nd',
        ];
        foreach ($safeClasses as $class) {
            $clean = $this->sanitizer()->clean("<strong class=\"{$class}\">OK</strong>");
            $this->assertStringContainsString("class=\"{$class}\"", $clean);
        }
    }

    /**
     * <details>/<summary> era stato ammesso per un "Leggi di più" nella
     * colonna Descrizione stato - tolto (Tiptap non li capisce, li
     * appiattisce in testo semplice), quindi non devono più sopravvivere
     * al sanitizer: nessun generatore li scrive più, e ammetterli senza
     * bisogno allarga la superficie del whitelist senza motivo.
     */
    public function test_strips_details_and_summary_tags(): void
    {
        $clean = $this->sanitizer()->clean('<td class="status-description">Teaser<details><summary>Leggi di più</summary>Resto del testo.</details></td>');

        $this->assertStringNotContainsString('<details>', $clean);
        $this->assertStringNotContainsString('<summary>', $clean);
        $this->assertStringContainsString('Resto del testo.', $clean);
    }

    public function test_strips_any_class_outside_the_safe_list(): void
    {
        $clean = $this->sanitizer()->clean('<p class="rating-ok evil-tracker">x</p>');

        $this->assertStringNotContainsString('class=', $clean);
    }

    public function test_strips_scripts_and_inline_event_handlers(): void
    {
        $clean = $this->sanitizer()->clean('<p onclick="alert(1)">hi</p><script>alert(2)</script>');

        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('<script', $clean);
    }
}
