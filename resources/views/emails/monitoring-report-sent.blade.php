{{--
    Corpo BREVE dell'email di invio report - prima mandavamo l'intero
    report (grafici, tabelle Salute PC, Presenze per utente...) come corpo
    dell'email stessa (Mail::html($fullReportHtml, ...)): il cliente si
    trovava un muro di HTML grezzo nella casella di posta invece di un
    messaggio leggibile. Ora il corpo è solo una breve descrizione di cosa
    è stato monitorato nel periodo; il report completo resta identico a
    prima (stessa vista monitoring-reports.print) ma allegato come file
    HTML scaricabile, non più incollato nel messaggio - richiesto
    esplicitamente ("il file html da scaricare deve essere così... questo
    nello screen rimanilo").

    @param \App\Models\MonitoringReport $report
    @param array{display_name: string, primary_color: string, ...}|null $branding da BrandingManager::resolve() - email HTML, colori sempre inline (niente var CSS, non tutti i client di posta la supportano)
--}}
@php($brandColor = ($branding['primary_color'] ?? null) ?: '#113ea8')
<div style="font-family: Arial, Helvetica, sans-serif; max-width: 560px; margin: 0 auto; color: #10182a;">
    <div style="background: {{ $brandColor }}; padding: 24px 28px; border-radius: 12px 12px 0 0;">
        <p style="margin: 0; color: #c7d6ff; font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase;">Report di monitoraggio</p>
        <h1 style="margin: 6px 0 2px; color: #ffffff; font-size: 22px;">{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}</h1>
        <p style="margin: 0; color: #dbe6ff; font-size: 13px;">Periodo: {{ $report->period_start->translatedFormat('F Y') }}</p>
    </div>

    <div style="background: #ffffff; border: 1px solid #e9ecf2; border-top: none; border-radius: 0 0 12px 12px; padding: 24px 28px;">
        <p style="margin: 0 0 14px; font-size: 14px; line-height: 1.6;">
            In allegato trovi il report completo dal
            {{ $report->period_start->translatedFormat('j F') }}
            al {{ $report->period_end->translatedFormat('j F Y') }}:
            stato di salute dei PC, presenze giorno per giorno e controlli di
            sicurezza (Safety Scanner), tutti aggiornati con i dati raccolti
            in questo periodo.
        </p>

        @php($summary = $report->pc_status_summary)
        @if (! empty($summary['total']))
            <table style="width: 100%; border-collapse: collapse; margin: 0 0 16px;">
                <tr>
                    <td style="text-align: center; padding: 10px 4px; background: #f0f5ff; border-radius: 8px 0 0 8px;">
                        <div style="font-size: 18px; font-weight: 700; color: {{ $brandColor }};">{{ $summary['total'] }}</div>
                        <div style="font-size: 10px; color: #6b7385; text-transform: uppercase;">PC monitorati</div>
                    </td>
                    <td style="text-align: center; padding: 10px 4px; background: #d9f2e6;">
                        <div style="font-size: 18px; font-weight: 700; color: #0f7a4b;">{{ $summary['ok'] ?? 0 }}</div>
                        <div style="font-size: 10px; color: #0f7a4b; text-transform: uppercase;">Perfetto</div>
                    </td>
                    <td style="text-align: center; padding: 10px 4px; background: #fdedcc;">
                        <div style="font-size: 18px; font-weight: 700; color: #9a6300;">{{ $summary['medium'] ?? 0 }}</div>
                        <div style="font-size: 10px; color: #9a6300; text-transform: uppercase;">Buono</div>
                    </td>
                    <td style="text-align: center; padding: 10px 4px; background: #fbe1df; border-radius: 0 8px 8px 0;">
                        <div style="font-size: 18px; font-weight: 700; color: #a3241f;">{{ $summary['critical'] ?? 0 }}</div>
                        <div style="font-size: 10px; color: #a3241f; text-transform: uppercase;">Critico</div>
                    </td>
                </tr>
            </table>
        @endif

        <p style="margin: 0; font-size: 13px; color: #6b7385;">
            Il report completo, con tutti i dettagli giorno per giorno, è
            allegato a questa email in formato HTML - si apre con qualunque
            browser, senza bisogno di altri programmi.
        </p>
    </div>

    <p style="margin: 16px 0 0; text-align: center; font-size: 11px; color: #a4abbb;">Wi-Fire Panel</p>
</div>
