<?php

namespace App\Support;

/**
 * Testo di partenza per ogni chiave configurabile dal gestionale (vedi
 * ReportTextResolver) - usato SOLO finché nessuno ha ancora scritto una
 * riga in report_message_templates per quella chiave/lingua: un
 * ambiente nuovo, senza nessuna personalizzazione, deve comunque produrre
 * un report completo e leggibile. Un root che vuole cambiare il tono o
 * tradurre non tocca questo file - scrive nella tabella dal gestionale
 * (Admin → Testi report); questo file resta il "di serie" di riferimento.
 *
 * Segnaposto tra {graffe}: sostituiti da ReportTextResolver::resolve() con
 * le variabili passate dal chiamante - il codice decide SOLO quale chiave
 * mostrare e quali variabili passare, mai il testo stesso (richiesto
 * esplicitamente, "Wi-Fire Business Insight" sezione 8).
 */
class ReportMessageDefaults
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            // --- Executive Summary (paragrafi indipendenti) ---
            'executive_summary.general_status' => 'Nel periodo analizzato il sistema ha monitorato {total} postazioni, delle quali {communicating} hanno fornito dati completi.',
            'executive_summary.general_status_nd_one' => ' 1 computer non risulta attualmente correttamente monitorato.',
            'executive_summary.general_status_nd_many' => ' {nd} computer non risultano attualmente correttamente monitorati.',
            'executive_summary.operations' => "L'attività digitale media rilevata è di {activity} al giorno.",
            'executive_summary.operations_with_inactivity' => "L'attività digitale media rilevata è di {activity} al giorno, con un'inattività stimata pari al {inactivity} del tempo osservato.",
            'executive_summary.pc_health_ok' => 'Dai dati disponibili non emergono criticità tecniche significative sulle postazioni monitorate.',
            'executive_summary.pc_health_one' => 'Una postazione presenta una criticità tecnica che richiede verifica.',
            'executive_summary.pc_health_many' => '{critical} postazioni presentano criticità tecniche che richiedono verifica.',
            'executive_summary.security_ok' => 'Nei controlli Safety Scanner disponibili non risultano rilevazioni di sicurezza nel periodo.',
            'executive_summary.security_warning' => 'I controlli Safety Scanner hanno prodotto una o più rilevazioni, indicate come risolte nel periodo.',
            'executive_summary.security_critical' => 'I controlli Safety Scanner hanno prodotto rilevazioni non ancora indicate come risolte: si consiglia verifica prioritaria.',
            'executive_summary.trend' => 'Rispetto al periodo precedente, {parts}.',
            'executive_summary.trend_activity_part' => "l'attività digitale media è variata di {delta}",
            'executive_summary.trend_anomalies_part' => 'gli utenti con anomalie sono variati di {delta}',
            'executive_summary.recommended_actions' => 'Si consiglia di: {actions}.',
            'executive_summary.action_verify_no_data' => 'verificare le postazioni che non stanno inviando dati (alimentazione e connettività)',
            'executive_summary.action_check_critical' => 'controllare le postazioni segnalate come critiche',
            'executive_summary.action_resolve_security' => 'verificare le rilevazioni di sicurezza ancora aperte',

            // --- Trend dei singoli KPI ---
            'trend.unchanged' => 'invariato rispetto al periodo precedente',
            'trend.changed' => '{delta}{percent} rispetto al periodo precedente',

            // --- Digital Health Score: trend complessivo ---
            'health_score.trend_up' => 'La situazione digitale generale è migliorata rispetto al mese precedente.',
            'health_score.trend_down' => 'La situazione digitale generale è peggiorata rispetto al mese precedente.',
            'health_score.trend_stable' => 'La situazione digitale generale è stabile rispetto al mese precedente.',

            // --- Executive Scorecard: titolo/descrizione per stato ---
            // "Livello di Attività Digitale", non "Operatività" (richiesto
            // esplicitamente: il Business Insight misura l'utilizzo delle
            // postazioni, mai la produttività o il rendimento delle persone).
            'scorecard.operations.title' => 'Livello di Attività Digitale',
            'scorecard.operations.ok.value' => 'REGOLARE',
            'scorecard.operations.ok.description' => "Nei dati disponibili non emergono anomalie nell'attività digitale.",
            'scorecard.operations.medium.value' => 'DA VERIFICARE',
            'scorecard.operations.medium.description' => "Alcuni utenti mostrano un'attività digitale da verificare.",
            'scorecard.operations.critical.value' => 'CRITICA',
            'scorecard.operations.critical.description' => 'Numerosi utenti mostrano un\'attività digitale anomala.',

            'scorecard.health.title' => 'Salute infrastruttura PC',
            'scorecard.health.nd.value' => 'N/D',
            'scorecard.health.nd.description' => 'Non risultano postazioni monitorate nel periodo.',
            'scorecard.health.ok.value' => 'BUONA',
            'scorecard.health.ok.description' => 'Dai dati disponibili non emergono criticità tecniche sulle postazioni.',
            'scorecard.health.medium.value' => 'DA VERIFICARE',
            'scorecard.health.medium.description' => 'Una parte limitata delle postazioni richiede un controllo.',
            'scorecard.health.critical.value' => 'CRITICA',
            'scorecard.health.critical.description' => 'Una quota significativa delle postazioni richiede intervento.',

            'scorecard.coverage.title' => 'Copertura monitoraggio',
            'scorecard.coverage.ok.value' => 'BUONA',
            'scorecard.coverage.ok.description' => 'La quasi totalità delle postazioni risulta comunicante nei dati disponibili.',
            'scorecard.coverage.medium.value' => 'DA MIGLIORARE',
            'scorecard.coverage.medium.description' => 'Una parte delle postazioni non sta comunicando: verifica consigliata.',
            'scorecard.coverage.critical.value' => 'INSUFFICIENTE',
            'scorecard.coverage.critical.description' => 'Molte postazioni non stanno comunicando: verifica necessaria.',
            'scorecard.coverage.nd.value' => 'N/D',
            'scorecard.coverage.nd.description' => 'Copertura non disponibile.',

            'scorecard.security.title' => 'Sicurezza endpoint',
            'scorecard.security.ok.value' => 'REGOLARE',
            'scorecard.security.ok.description' => 'Nei controlli Safety Scanner disponibili non risultano rilevazioni nel periodo.',
            'scorecard.security.medium.value' => 'DA VERIFICARE',
            'scorecard.security.medium.description' => 'Rilevazioni indicate come risolte nel periodo.',
            'scorecard.security.critical.value' => 'CRITICA',
            'scorecard.security.critical.description' => 'Rilevazioni non ancora indicate come risolte.',
            'scorecard.security.nd.value' => 'N/D',
            'scorecard.security.nd.description' => 'Safety Scanner non ancora configurato per questo cliente.',

            'scorecard.anomalies.title' => 'Anomalie operative',
            'scorecard.anomalies.ok.value' => 'NON RILEVATE',
            'scorecard.anomalies.ok.description' => 'Nei dati disponibili non emergono anomalie operative nel periodo.',
            'scorecard.anomalies.medium.value' => '{count} DA VERIFICARE',
            'scorecard.anomalies.medium.description' => 'Alcuni utenti mostrano un comportamento digitale da verificare.',

            // --- Cosa richiede attenzione / Azioni consigliate ---
            'needs_attention.no_data_one' => '1 postazione non sta inviando dati',
            'needs_attention.no_data_many' => '{nd} postazioni non stanno inviando dati',
            'needs_attention.critical_one' => '1 PC presenta una criticità tecnica',
            'needs_attention.critical_many' => '{critical} PC presentano criticità tecniche',
            'needs_attention.anomalies_one' => "1 utente mostra un'attività digitale da verificare",
            'needs_attention.anomalies_many' => "{count} utenti mostrano un'attività digitale da verificare",
            'needs_attention.security_critical' => 'Safety Scanner mostra rilevazioni non ancora risolte',

            'recommended_action.no_data' => 'Verificare le postazioni che non stanno inviando dati (alimentazione e connettività).',
            'recommended_action.critical_one' => 'Controllare la postazione segnalata come critica.',
            'recommended_action.critical_many' => 'Controllare le postazioni segnalate come critiche.',
            'recommended_action.security' => 'Verificare le rilevazioni di sicurezza indicate dal Safety Scanner come ancora aperte.',
            'recommended_action.anomalies' => 'Verificare gli utenti con attività digitale significativamente diversa dal solito.',

            // --- Header report ---
            'header.eyebrow' => 'Wi-Fire Business Insight',
            'header.subtitle' => 'Report Direzionale',
            'header.version' => '1.0',

            // --- Introduzione dashboard (correzione Business Insight V2,
            // Step 7, 15/09/2026): testi prima scritti direttamente in
            // executive-dashboard.blade.php, ora configurabili come il
            // resto della Executive Dashboard. ---
            'intro.eyebrow' => 'La tua infrastruttura, in sintesi',
            'intro.title' => 'Come sta andando la tua azienda',
            'intro.lead' => 'Partiamo dal quadro generale, poi potrai entrare nei dettagli tecnici quando lo desideri.',

            // --- Digital Health Score: descrizione della formula ---
            'health_score.formula' => 'Media pesata di copertura monitoraggio, salute infrastruttura, Safety Scanner e anomalie operative.',

            // --- Titoli/descrizioni dei riquadri della dashboard a
            // schermo (correzione Business Insight V2, Step 7) - stesso
            // principio delle altre chiavi: un root può personalizzarli
            // dal gestionale senza toccare il codice. ---
            'tiles.details.title' => 'Dettagli tecnici',
            'tiles.details.caption' => 'Salute infrastruttura, tabella PC ed eventi Windows',
            'tiles.activity.title' => 'Attività PC',
            'tiles.activity.caption' => 'Attività digitale rilevata per postazione',
            'tiles.safety.title' => 'Safety Scanner',
            'tiles.safety.caption' => 'Controlli di sicurezza periodici sulle postazioni',
            'tiles.comparison.title' => 'Confronto mensile',
            'tiles.comparison.caption' => 'Cosa è cambiato rispetto al mese precedente',
            'tiles.trend.title' => 'Trend storico',
            'tiles.trend.caption' => 'Andamento nel tempo degli indicatori',
            'tiles.notes.title' => 'Note e disclaimer',
            'tiles.notes.caption' => 'Come interpretare i dati di questo report',

            // --- Disclaimer ---
            'disclaimer.activity' => "I dati relativi all'attività digitale rappresentano esclusivamente informazioni tecniche rilevate attraverso le postazioni monitorate. Non costituiscono, isolatamente, una misura della produttività, della qualità o dell'effettiva durata della prestazione lavorativa: attività svolte telefonicamente, in riunione, presso clienti o su apparecchiature esterne potrebbero non essere rappresentate.",
            // Sezione finale "Nota sull'interpretazione dei dati" (richiesta
            // esplicitamente, sprint tutele/tutorial V2, 11/09/2026) - testo
            // predefinito, sovrascritto dal Disclaimer del Branding Manager
            // quando il cliente ne ha valorizzato uno proprio (vedi
            // print.blade.php: $branding['disclaimer_text'] ha sempre la
            // precedenza).
            'disclaimer.final_title' => "Nota sull'interpretazione dei dati",
            'disclaimer.final' => "Il Business Insight elabora dati tecnici provenienti dalle postazioni e dai sistemi monitorati con finalità di assistenza, sicurezza, continuità operativa e gestione dell'infrastruttura informatica.\n\nLe informazioni relative ad attività digitale, sessioni, accessi, inattività o utilizzo delle postazioni devono essere interpretate come indicatori tecnici e non come strumenti autonomi di valutazione della produttività, della presenza effettiva o della prestazione lavorativa dei singoli utenti.\n\nEventuali anomalie devono essere verificate nel contesto operativo reale, considerando assenze, riunioni, attività telefoniche, lavoro fuori postazione, problemi di rete, postazioni non comunicanti o dati incompleti.\n\nL'utilizzo del report deve avvenire nel rispetto delle informative privacy, delle policy aziendali e della normativa applicabile in materia di protezione dei dati personali e controlli a distanza.",
            // Nota breve email (sezione 1.4) - discreta, sotto il corpo
            // principale del messaggio.
            'disclaimer.email' => 'Il report allegato contiene indicatori tecnici sullo stato delle postazioni, sulla copertura del monitoraggio e sui controlli di sicurezza. I dati di attività digitale devono essere interpretati come rilevazioni tecniche dei sistemi monitorati e non come misurazione diretta della produttività o della presenza del personale.',

            // --- Eventi Windows da verificare (Fase 3 "Nuovi controlli
            // PC", 15/09/2026, richiesto esplicitamente: terminologia
            // professionale, mai "PC guasto"/"errore certo" - vedi
            // DeviceUptimeAnalyzer::windowsEventsSummary()) ---
            'windows_events.title' => 'Eventi Windows da verificare',
            'windows_events.caption' => 'Segnali tecnici rilevati dal sistema operativo delle postazioni nel periodo.',
            'windows_events.type.unexpected_shutdown' => 'Spegnimento anomalo',
            'windows_events.type.unexpected_reboot' => 'Riavvio inatteso',
            'windows_events.ok.description' => 'Nessun segnale tecnico rilevato negli eventi di sistema Windows nel periodo.',
            'windows_events.ok.action' => 'Nessuna azione necessaria.',
            'windows_events.medium.description' => 'Rilevati {count} segnali tecnici nel periodo (es. spegnimenti non corretti o riavvii inattesi): da monitorare.',
            'windows_events.medium.action' => 'Verificare alimentazione, stabilità del sistema e log Windows locali.',
            'windows_events.critical.description' => 'Rilevati {count} segnali tecnici nel periodo, un numero che richiede verifica prioritaria.',
            'windows_events.critical.action' => 'Verificare alimentazione, UPS, driver, aggiornamenti e log Windows locali.',
            // Ciclo automatico regolare (correzione 16/09/2026, caso reale:
            // 55 spegnimenti nel mese a intervalli quasi identici - un
            // timer/presa di risparmio energetico, non un guasto) - il
            // conteggio resta vero, ma la gravità non allarma per qualcosa
            // di quasi certamente intenzionale (vedi DeviceUptimeAnalyzer::
            // isRegularAutomatedCycle()).
            'windows_events.regular_cycle.description' => 'Rilevati {count} spegnimenti/riavvii nel periodo, a intervalli molto regolari tra loro: pattern compatibile con uno spegnimento automatico programmato (es. timer di risparmio energetico), non con un guasto hardware.',
            'windows_events.regular_cycle.action' => 'Verificare che lo spegnimento/riavvio periodico sia intenzionale; se lo è, nessuna azione necessaria.',
            // Assistente Wi-Fire (Tutorial contestuale) - stessa idea di
            // spiegazione neutra già usata per gli altri dati tecnici.
            'windows_events.tutorial.explanation' => 'Questa voce riepiloga eventi tecnici Windows rilevati dalla postazione. La presenza di eventi non indica necessariamente un guasto, ma può evidenziare spegnimenti non corretti, riavvii inattesi o segnali da verificare.',
            'windows_events.tutorial.action' => 'Controllare alimentazione, aggiornamenti, driver, stabilità del sistema e log Windows locali.',
        ];
    }
}
