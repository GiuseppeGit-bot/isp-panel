<?php

namespace App\Support;

use App\Models\ReportMessageTemplate;

/**
 * Motore a regole per i testi della Executive Dashboard (piano "Wi-Fire
 * Business Insight", sezione 8, richiesto esplicitamente): il codice dei
 * builder decide SOLO quale messaggio mostrare (quale chiave) e quali
 * variabili sostituire - il contenuto vero del messaggio viene da qui,
 * dal gestionale (report_message_templates) se qualcuno l'ha personalizzato,
 * altrimenti dal "di serie" (ReportMessageDefaults).
 *
 * Tutte le righe della tabella per la lingua richiesta vengono caricate in
 * UNA sola query e tenute in cache per tutta la request (un report genera
 * decine di resolve() nella stessa chiamata) - non una query per ogni
 * singolo testo.
 */
class ReportTextResolver
{
    /** @var array<string, array<string, string>> locale => [key => content] */
    private array $cache = [];

    public function resolve(string $key, array $variables = [], string $locale = 'it'): string
    {
        $templates = $this->templatesFor($locale);
        $content = $templates[$key] ?? ReportMessageDefaults::all()[$key] ?? $key;

        return strtr($content, $this->prepareVariables($variables));
    }

    /**
     * @return array<string, string>
     */
    private function templatesFor(string $locale): array
    {
        if (! isset($this->cache[$locale])) {
            $this->cache[$locale] = ReportMessageTemplate::query()
                ->where('locale', $locale)
                ->pluck('content', 'key')
                ->all();
        }

        return $this->cache[$locale];
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, string>
     */
    private function prepareVariables(array $variables): array
    {
        $prepared = [];
        foreach ($variables as $name => $value) {
            $prepared['{'.$name.'}'] = (string) $value;
        }

        return $prepared;
    }
}
