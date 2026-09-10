<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

class ReportHtmlSanitizer
{
    /**
     * Uniche classi CSS ammesse nel report: non "class libera" (rischio
     * XSS/CSS injection), solo questi nomi fissi - usati da
     * WindowsHostReportRenderer per colorare il badge di rating.
     * rating-ok/medium/critical/unknown per il riepilogo in cima;
     * status-square-1..5 (1=critico forte, 5=ok) per il quadrato colorato
     * della colonna "Stato" della tabella PC per PC, un colore per ogni
     * punteggio esatto invece dei soli 3 raggruppamenti;
     * status-description per il carattere più piccolo della colonna
     * "Descrizione stato" (WindowsHostReportRenderer::descriptionCell()).
     * password-expiry-* colora l'intera cella "Scadenza" in base ai
     * giorni rimasti. metric-ok/medium/critical/nd colora a tutta cella
     * le colonne Disco libero/RAM/Inattività/Media ore/Problemi attivi
     * della tabella PC e Stato/Aggiornamento firmware/Problemi attivi
     * degli apparati di rete - stessi 4 colori del riepilogo in cima
     * (MonitoringReport::pc_status_summary), vedi
     * WindowsHostReportRenderer::metricCell().
     * Sopravvivono a un salvataggio manuale dell'editor, a differenza di
     * "style" libero.
     *
     * @var list<string>
     */
    private const SAFE_CLASSES = [
        'rating-ok', 'rating-medium', 'rating-critical', 'rating-unknown',
        'status-square-1', 'status-square-2', 'status-square-3', 'status-square-4', 'status-square-5',
        'status-description',
        'password-expiry-critical', 'password-expiry-warning', 'password-expiry-caution', 'password-expiry-ok',
        'metric-ok', 'metric-medium', 'metric-critical', 'metric-nd',
    ];

    public function clean(string $html): string
    {
        $html = strip_tags($html, '<p><br><h1><h2><h3><h4><strong><b><em><i><u><s><mark><blockquote><ul><ol><li><a><table><thead><tbody><tr><th><td><hr>');
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($document->getElementsByTagName('*') as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $safeLink = $element->tagName === 'a'
                    && $attribute->name === 'href'
                    && preg_match('/^(https?:|mailto:)/i', $attribute->value);
                $safeAlignment = $attribute->name === 'style'
                    && preg_match('/^text-align:\s*(left|center|right|justify);?$/i', $attribute->value);
                $safeClass = $attribute->name === 'class'
                    && in_array($attribute->value, self::SAFE_CLASSES, true);
                if (! $safeLink && ! $safeAlignment && ! $safeClass) {
                    $element->removeAttribute($attribute->name);
                }
            }
        }

        $wrapper = $document->getElementsByTagName('div')->item(0);
        $clean = '';
        foreach ($wrapper?->childNodes ?? [] as $child) {
            $clean .= $document->saveHTML($child);
        }

        return $clean;
    }
}
