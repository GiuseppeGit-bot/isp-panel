<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>Report di monitoraggio - {{ $report->customer->name }}</title>
    <style>
        /* Branding Manager (piano "Business Insight Engine", 10/09/2026):
           colore identitario del cliente al posto del blu Wi-Fire fisso -
           SOLO per gli usi "di identità" (intestazione, link, pulsanti,
           titoli di sezione), MAI per i colori di stato (verde/giallo/
           rosso/grigio dei tier ok/medium/critical/nd, definiti sotto con
           valori fissi) - quelli devono restare uguali per ogni cliente,
           altrimenti "critico" potrebbe diventare dello stesso colore del
           brand e sparire visivamente. ?? qui: report vecchi/chiamate
           dirette alla vista senza $branding (alcuni test) restano
           identici a prima, stesso blu di sempre. */
        :root {
            --brand-primary: {{ ($branding['primary_color'] ?? null) ?: '#113ea8' }};
            --brand-secondary: {{ ($branding['secondary_color'] ?? null) ?: '#eef5ff' }};
        }
        /* Documento HTML ottimizzato sia per lo schermo sia per la stampa
           A4 eseguita direttamente dal browser. */
        @page {
            size: A4;
            margin: 14mm 12mm 16mm;
        }
        @page:first { margin-top: 8mm; }
        * { box-sizing: border-box; }
        body {
            background: #ffffff;
            color: #171a2b;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10pt;
            line-height: 1.6;
        }
        h1 { font-size: 20pt; margin: 0; color: #ffffff; }
        h2 {
            color: var(--brand-primary);
            font-size: 13pt;
            margin: 26px 0 10px;
            padding-bottom: 6px;
            border-bottom: 2px solid var(--brand-secondary);
        }
        h3 { color: #383d59; font-size: 11pt; margin: 18px 0 7px; }
        p { margin: 7px 0; }
        ul, ol { margin: 6px 0; padding-left: 18px; }
        blockquote { border-left: 3px solid #85b8ff; color: #4b5170; margin: 10px 0; padding-left: 12px; }

        table { border-collapse: collapse; margin: 10px 0 16px; width: 100%; font-size: 8.3pt; }
        thead { display: table-header-group; } /* ripete l'intestazione ad ogni pagina se la tabella si spezza */
        th, td { border: 1px solid #d9dce7; padding: 6px 7px; text-align: left; vertical-align: top; }
        th { background: var(--brand-primary); color: #ffffff; font-size: 7.6pt; font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; }
        tbody tr:nth-child(even) td { background: #f6f7fb; }

        /* "Salute PC" (8 colonne, "Ultimo aggiornamento Windows" tolta su
           richiesta esplicita per lasciare più spazio alle altre): senza
           larghezze dedicate "Descrizione stato" (l'unico testo lungo)
           resta stretta e va a capo su tante righe - la tabella sembra
           "compressa" (segnalato dall'utente). Nome/IP-DNS abbastanza
           larghe da non aver mai bisogno di andare a capo (richiesto
           esplicitamente) - non è il testo ad essere stato accorciato,
           resta quello di sempre, solo lo spazio ridistribuito. */
        table.health-table th:nth-child(1), table.health-table td:nth-child(1) { width: auto; }
        table.health-table th:nth-child(2), table.health-table td:nth-child(2) { width: auto; }
        table.health-table th:nth-child(3), table.health-table td:nth-child(3) { width: auto; }
        table.health-table th:nth-child(4), table.health-table td:nth-child(4) { width: auto; }
        table.health-table th:nth-child(5), table.health-table td:nth-child(5) { width: auto; }
        table.health-table th:nth-child(6), table.health-table td:nth-child(6) { width: auto; }
        table.health-table th:nth-child(7), table.health-table td:nth-child(7) { width: auto; }
        table.health-table th:nth-child(8), table.health-table td:nth-child(8) { width: auto; }
        /* "STATO" (5 lettere, maiuscolo, senza spazi) non ci stava nella
           colonna da 5% di prima e sconfinava dentro l'intestazione della
           colonna accanto (segnalato con screenshot: "STATO" sovrapposto a
           "DISCO LIBERO") - allargata la colonna sopra, e in più
           un'intestazione senza spazi può sempre andare a capo come
           ultima risorsa invece di uscire dalla cella. */
        table.health-table th { overflow-wrap: break-word; }

        .document-content { margin: 0 auto; max-width: 1120px; padding: 0 40px; }

        footer { border-top: 1px solid #d9dce7; color: #8a90ab; font-size: 7.6pt; margin-top: 30px; padding-top: 8px; }
        footer .confidential { float: right; }

        /* Riepilogo numerico formale del parco PC. */
        .glance-table { border: none; margin: 4px 0 22px; }
        .glance-table td { border: none; padding: 3px; vertical-align: top; }
        .glance-card { border-radius: 8px; padding: 12px 10px; text-align: center; }
        .glance-card .num { display: block; font-size: 19pt; font-weight: 700; line-height: 1.1; }
        .glance-card .lbl { display: block; margin-top: 4px; font-size: 7.3pt; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; }
        .glance-total { background: var(--brand-secondary); color: var(--brand-primary); }
        .glance-total .lbl { color: #144fd1; }
        .glance-ok { background: #e9f8ef; color: #0e5c36; }
        .glance-ok .lbl { color: #137a47; }
        .glance-medium { background: #fff4d9; color: #7a4d00; }
        .glance-medium .lbl { color: #9b6200; }
        .glance-critical { background: #ffe8e6; color: #8f1b12; }
        .glance-critical .lbl { color: #b42318; }
        .glance-nd { background: #eceef4; color: #383d59; }
        .glance-nd .lbl { color: #4b5170; }

        /* Fase 1 "Wi-Fire Business Insight": copertina direzionale.
           Nuovo colore "info" (blu, richiesto esplicitamente): dato
           disponibile e neutro, non un giudizio positivo/negativo -
           diverso da "nd" (dato davvero mancante). */
        .glance-info { background: var(--brand-secondary); color: var(--brand-primary); }
        .glance-info .lbl { color: #1d4fc4; }

        /* Digital Health Score - primo elemento della pagina. */
        {{--
            Correzione Business Insight V2 (15/09/2026, richiesto
            esplicitamente): bordo dello stesso colore del testo/stato -
            coerenza visiva tra bordo e contenuto, stesso principio già
            applicato ai tile (v2-tile-status-*) e alle .glance-card.
        --}}
        .health-score { text-align: center; padding: 18px 10px 14px; margin: 6px 0 18px; border-radius: 10px; border: 1px solid transparent; }
        .health-score-ok { background: #e9f8ef; border-color: #a7e0bd; }
        .health-score-medium { background: #fff4d9; border-color: #f0cf87; }
        .health-score-critical { background: #ffe8e6; border-color: #f3b3ac; }
        .health-score-number { font-size: 34pt; font-weight: 700; line-height: 1; }
        .health-score-ok .health-score-number { color: #0e5c36; }
        .health-score-medium .health-score-number { color: #7a4d00; }
        .health-score-critical .health-score-number { color: #8f1b12; }
        .health-score-max { font-size: 13pt; font-weight: 600; opacity: 0.6; }
        .health-score-label { font-size: 9pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; margin-top: 2px; }
        .health-score-trend { margin-top: 8px; font-size: 8.3pt; font-weight: 600; }
        .health-score-formula { margin: 8px auto 0; max-width: 420px; font-size: 6.6pt; color: #6b7385; font-style: italic; }

        {{--
            Correzione Business Insight V2 (15/09/2026, richiesto
            esplicitamente): a schermo la home resta un launcher pulito
            (solo Digital Health Score + riquadri); il riepilogo KPI/
            scorecard sotto esiste SOLO per la stampa/PDF, che deve restare
            un documento tecnico completo - stessi dati, stesso markup di
            prima, invariato in tutto tranne la visibilità a schermo.
        --}}
        .v2-print-only-block { display: none; }
        @media print {
            .v2-print-only-block { display: block !important; }
        }
        .exec-kpi-table { border-collapse: separate; border-spacing: 6px; margin: 10px 0 16px; }
        .exec-kpi-table td { border: none; padding: 0; }
        .exec-trend { display: block; margin-top: 5px; font-size: 6.6pt; font-weight: 600; opacity: 0.85; }
        .exec-scorecard { border-collapse: separate; border-spacing: 6px; margin: 8px 0 16px; }
        .exec-scorecard td { border: none; padding: 0; vertical-align: top; }
        .exec-card { border-radius: 8px; padding: 12px 10px; text-align: center; min-height: 108px; }
        .exec-card-icon { display: block; font-size: 15pt; font-weight: 700; line-height: 1; }
        .exec-card-title { display: block; margin-top: 6px; font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }
        .exec-card-status { display: block; margin-top: 4px; font-size: 9.5pt; font-weight: 700; }
        .exec-card-description { display: block; margin-top: 5px; font-size: 6.6pt; line-height: 1.4; }
        .exec-card-ok { background: #e9f8ef; color: #0e5c36; }
        .exec-card-medium { background: #fff4d9; color: #7a4d00; }
        .exec-card-critical { background: #ffe8e6; color: #8f1b12; }
        .exec-card-nd { background: #eceef4; color: #383d59; }

        .exec-actions-list, .exec-attention-list, .exec-changed-list { list-style: none; padding-left: 0; margin: 6px 0 16px; }
        .exec-actions-list li { padding: 7px 10px; margin-bottom: 5px; background: var(--brand-secondary); border-left: 3px solid var(--brand-primary); border-radius: 4px; }
        .exec-attention-list li { padding: 7px 10px; margin-bottom: 5px; background: #fff4d9; border-left: 3px solid #e8a800; border-radius: 4px; }
        .exec-changed-list li { padding: 5px 0; }
        .exec-arrow-up { color: #0e5c36; font-weight: 700; }
        .exec-arrow-down { color: #b42318; font-weight: 700; }
        .exec-arrow-flat { color: #6b7385; font-weight: 700; }
        .exec-disclaimer { margin-top: 20px; font-size: 6.8pt; color: #6b7385; font-style: italic; }
        .v2-interpretation-note { margin-top: 22px; padding: 14px 16px; border: 1px solid #e4e8f0; border-radius: 10px; background: #fafbfd; }
        .v2-interpretation-note h3 { margin: 0 0 8px; font-size: 9.5pt; color: #384158; }
        .v2-interpretation-note p { margin: 0 0 8px; font-size: 7.8pt; line-height: 1.5; color: #667085; }
        .v2-interpretation-note p:last-child { margin-bottom: 0; }
        .v2-data-note { margin-top: 8px; font-size: 7.2pt; color: #8892a6; font-style: italic; max-width: 68ch; }

        .chart-block { margin: 4px 0 20px; }
        .v2-chart-card { min-height: 210px; padding: 14px 16px 12px; border: 1px solid var(--v2-line); border-radius: 12px; background: #fff; box-shadow: 0 5px 16px rgba(15,42,94,.05); }
        .chart-row > tbody > tr { vertical-align: top; }
        .chart-row > tbody > tr > td { height: 244px; }
        .v2-chart-card { height: 100%; display: flex; flex-direction: column; }
        .v2-chart-card svg { display: block; margin: auto; }
        .v2-chart-card h2 { margin-top: 0; margin-bottom: 8px; font-size: 11.5pt; }
        .v2-chart-card p { margin: 4px 0 8px; color: var(--v2-muted); font-size: 8.5pt; }
        .v2-chart-note { font-size: 7.5pt !important; }

        /* Torta e media ore affiancate nel documento. */
        table.chart-row { border: none; margin: 4px 0 18px; table-layout: fixed; }
        table.chart-row tr, table.chart-row td { border: none; background: none; }
        table.chart-row td { width: 50%; vertical-align: top; padding: 0 14px 0 0; }
        table.chart-row td:last-child { padding-right: 0; }
        table.chart-row h2 { margin-top: 0; }

        /* Legenda orizzontale sopra la torta (_status-legend.blade.php):
           elementi inline-block dentro un blocco vanno a
           capo da soli in una colonna stretta, come le parole di un
           paragrafo. */
        .status-legend { margin: 2px 0 8px; }
        .status-legend-item { display: inline-block; margin: 0 8px 3px 0; font-size: 7.6pt; white-space: nowrap; }
        .status-legend-dot { display: inline-block; width: 8px; height: 8px; margin-right: 3px; }
        .status-legend-total { display: inline-block; font-size: 7.6pt; color: #64748b; }

        /* Badge di rating (WindowsHostReportRenderer) - stessi colori del PDF ADMonitorPro. */
        .rating-ok { color: #0e5c36; background: #e9f8ef; padding: 3px 10px; border-radius: 10px; }
        .rating-medium { color: #7a4d00; background: #fff4d9; padding: 3px 10px; border-radius: 10px; }
        .rating-critical { color: #8f1b12; background: #ffe8e6; padding: 3px 10px; border-radius: 10px; }
        .rating-unknown { color: #4b5170; background: #eceef4; padding: 3px 10px; border-radius: 10px; }
        /* Cella "Stato" PIENA col voto dentro (1 rosso forte ... 5 verde),
           colore a tutta cella (classe sul <td> stesso) - stesse regole di
           resources/css/app.css. */
        .status-square-1, .status-square-2, .status-square-3, .status-square-4, .status-square-5 {
            border-radius: 0; font-weight: 700; color: #ffffff; text-align: center; font-size: 10.5pt;
        }
        /* La regola zebra `tbody tr:nth-child(even) td` è più specifica
           di una singola classe. Questi selettori includono volutamente la
           riga pari, così lo stato resta colorato su tutte le righe. */
        tbody tr:nth-child(even) td.status-square-1, td.status-square-1 { background: #6c140d; }
        tbody tr:nth-child(even) td.status-square-2, td.status-square-2 { background: #b42318; }
        tbody tr:nth-child(even) td.status-square-3, td.status-square-3 { background: #c9860a; }
        tbody tr:nth-child(even) td.status-square-4, td.status-square-4 { background: #f0a521; }
        tbody tr:nth-child(even) td.status-square-5, td.status-square-5 { background: #137a47; }

        /* Colonna "Descrizione stato": carattere più piccolo, e a schermo
           troncata su una riga (richiesto esplicitamente: la riga della
           tabella deve restare corta come "Password in scadenza", non
           alta quanto il testo più lungo) - si espande al passaggio del
           mouse per leggerla tutta, senza spostare le righe sotto
           (position:absolute). In stampa/PDF il testo torna SEMPRE intero
           (vedi @media print sotto): al passaggio del mouse non serve a
           niente su carta, e non deve sparire nulla di scritto. */
        table.health-table { table-layout: auto; }
        /* Correzione Fase 3 (15/09/2026, richiesto esplicitamente): niente
           più tooltip in hover ("niente title nativo browser, niente
           testo enorme nella cella") - la cella mostra solo un'etichetta
           breve + un pulsante "Dettaglio" che apre il popup Assistente
           Wi-Fire con la descrizione completa (stessa logica di ogni
           altro campo cliccabile della tabella). */
        td.status-description { font-size: 8pt; white-space: nowrap; }
        .v2-print-only { display: none; }
        @media print {
            .v2-print-only { display: inline; }
            td.status-description { white-space: normal; font-size: 7.6pt; line-height: 1.4; }
        }
        tbody tr:nth-child(even) td.password-expiry-critical, td.password-expiry-critical { background: #b42318; color: #ffffff; font-weight: 700; }
        tbody tr:nth-child(even) td.password-expiry-warning, td.password-expiry-warning { background: #e07b0e; color: #ffffff; font-weight: 700; }
        tbody tr:nth-child(even) td.password-expiry-caution, td.password-expiry-caution { background: #facc15; color: #422006; font-weight: 700; }
        tbody tr:nth-child(even) td.password-expiry-ok, td.password-expiry-ok { background: #16a34a; color: #ffffff; font-weight: 700; }

        /* Colonne "a colpo d'occhio" della tabella PC e degli apparati di
           rete - stessi 4 colori del riepilogo qui sopra (.glance-*). */
        tbody tr:nth-child(even) td.metric-ok, td.metric-ok { background: #e9f8ef; color: #0e5c36; font-weight: 700; }
        tbody tr:nth-child(even) td.metric-medium, td.metric-medium { background: #fff4d9; color: #7a4d00; font-weight: 700; }
        tbody tr:nth-child(even) td.metric-critical, td.metric-critical { background: #ffe8e6; color: #8f1b12; font-weight: 700; }
        tbody tr:nth-child(even) td.metric-nd, td.metric-nd { background: #eceef4; color: #383d59; font-weight: 700; }

        /* Dettaglio completo "Presenze per PC" (WindowsHostReportRenderer::
           presenceByUser()): <details> nativo, nessun JavaScript - unico
           modo per un blocco richiudibile che sopravvive anche dentro un
           client di posta e non passa mai da Tiptap (non è dentro
           il documento ufficiale del Repository. Integrato dentro la riga
           stessa del PC (una <tr> a piena larghezza subito sotto),
           non come elenco separato dopo la tabella - così è chiaro a
           quale PC appartiene ogni dettaglio. */
        details { border: 1px solid #aab2c5; border-radius: 0; margin: 0; padding: 10px 14px; font: inherit; }
        details table { margin: 10px 0 2px; font: inherit; }
        details th, details td { border-color: #aab2c5; }
        summary { color: var(--brand-primary); cursor: pointer; font: inherit; font-weight: 700; }
        .v2-detail-trigger { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #cbd8ea; border-radius: 8px; background: #f7faff; color: var(--brand-primary); padding: 7px 11px; transition: background .16s ease, border-color .16s ease, transform .16s ease; }
        .v2-detail-trigger:hover { border-color: var(--brand-primary); background: #eaf2ff; transform: translateY(-1px); }
        .v2-detail-trigger span { display: inline-block; font-size: 12pt; line-height: .8; transition: transform .16s ease; }
        details[open] > .v2-detail-trigger span { transform: rotate(180deg); }

        /* Pulsante compatto "· Dettaglio" per le celle della tabella
           Salute PC che aprono il popup Assistente Wi-Fire invece di
           mostrare tutto il testo in cella (Fase 3, correzione tabella
           Salute PC, 15/09/2026, richiesto esplicitamente) - stesso
           principio di .v2-detail-trigger ma più piccolo, pensato per
           stare dentro una cella di tabella stretta. */
        .v2-cell-detail-btn { border: 0; background: transparent; color: var(--brand-primary); font: inherit; font-size: 8pt; font-weight: 700; cursor: pointer; padding: 0; text-decoration: underline dotted; text-underline-offset: 2px; }
        .v2-cell-detail-btn:hover { text-decoration-style: solid; }

        /* Filtri rapidi/ricerca/ordinamento tabella Salute PC (richiesto
           esplicitamente, 15/09/2026) - solo a schermo (.no-print), JS
           vanilla, nessun impatto sulla stampa/PDF. */
        .v2-pc-table-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin: 10px 0 12px; }
        .v2-pc-table-summary { flex-basis: 100%; margin: 0; font-size: 8.6pt; color: var(--v2-muted); font-weight: 600; }
        .v2-pc-table-search input { border: 1px solid var(--v2-line); border-radius: 8px; padding: 6px 10px; font: inherit; font-size: 8.4pt; min-width: 220px; }
        .v2-pc-table-filters { display: flex; flex-wrap: wrap; gap: 6px; }
        .v2-pc-filter-btn { border: 1px solid var(--v2-line); border-radius: 100px; background: #fff; color: #383d59; font: inherit; font-size: 7.8pt; font-weight: 600; padding: 4px 11px; cursor: pointer; transition: background .15s ease, border-color .15s ease, color .15s ease; }
        .v2-pc-filter-btn:hover { border-color: var(--brand-primary); }
        .v2-pc-filter-btn.is-active { background: var(--brand-primary); border-color: var(--brand-primary); color: #fff; }
        .v2-pc-sort-btn { display: inline-flex; align-items: center; gap: 4px; border: 0; background: transparent; font: inherit; font-weight: 700; color: inherit; cursor: pointer; padding: 0; }
        .v2-pc-sort-btn [data-pc-sort-arrow] { font-size: 6.5pt; }
        tr[hidden] { display: none; }
        .pc-print-button {
            background: #ffffff; border: 1px solid #aab2c5; border-radius: 0; color: var(--brand-primary);
            cursor: pointer; font: inherit; font-size: 8pt; font-weight: 700; margin: 8px 0 0; padding: 5px 10px;
        }
        /* L'apertura vera di ogni <details> per la stampa (non un trucco
           CSS) è nello script in fondo alla pagina - vedi il commento lì
           per il perché: Chrome nasconde il contenuto di <details> chiusa
           con un meccanismo interno che "display: block !important" sul
           figlio non riesce a scavalcare (verificato per davvero: il
           contenuto restava invisibile anche forzando quella regola). */
        /* Zebra manuale per PC (non nth-child): ogni PC occupa 2 <tr> qui
           (riga riassuntiva + riga dettaglio), quindi l'alternanza
           automatica pari/dispari colorerebbe sempre e solo le righe
           dettaglio, mai quelle riassuntive - vedi .alt-row sotto. */
        table.presence-table tbody tr:nth-child(even) td { background: inherit; }
        table.presence-table tr.alt-row td { background: #f6f7fb; }
        tr.presence-detail-row td { background: #ffffff; border: none; padding: 0 0 10px; }
        /* Stampando TUTTO il report (pulsante "Stampa tutto", non quello
           principale), ogni <details> chiusa deve uscire comunque per
           intero - altrimenti in PDF resterebbe solo la riga "Vedi il
           dettaglio completo", senza la tabella sotto. Mira solo alla
           <table> (non anche al <button>, come farebbe un generico
           ":not(summary)"): il bottone "Stampa questo PC" deve restare
           nascosto qui, lo nasconde già .no-print.

           Con il pulsante PRINCIPALE ("Stampa/Salva come PDF", nessuna
           delle due classi sotto) invece la riga "Vedi il dettaglio
           completo di X" NON deve comparire affatto - richiesto
           esplicitamente: un link cliccabile che in stampa non porta a
           nulla non ha senso lì, meglio nasconderlo del tutto invece di
           lasciarlo come testo morto. */
        @media print {
            body.printing-full-detail details:not([open]) > table { display: block !important; }
            body:not(.printing-full-detail):not(.printing-single-pc) tr.presence-detail-row { display: none !important; }
        }

        /* "Stampa questo PC" (pulsante dentro ogni <details>, vedi lo
           script in fondo alla pagina): niente link/PDF generato sul
           server, richiesto esplicitamente - solo la stampa del browser
           (la stessa di "Stampa/Salva come PDF" già in fondo alla pagina)
           ristretta a una sola tabella. #single-pc-print-area è un
           contenitore vuoto, figlio diretto di <body>, riempito al volo
           con una copia della tabella cliccata - nascondere "body > *"
           tranne lui evita il problema di nascondere un antenato del
           blocco originale (che nasconderebbe anche lui). */
        #single-pc-print-area { display: none; }
        @media print {
            body.printing-single-pc > *:not(#single-pc-print-area) { display: none !important; }
            body.printing-single-pc #single-pc-print-area { display: block !important; }
        }

        .print-actions { margin: 28px auto 0; text-align: center; }
        .print-button {
            background: var(--brand-primary); border: 0; border-radius: 8px; color: #ffffff;
            cursor: pointer; font: inherit; font-weight: 700; padding: 11px 22px;
        }
        .print-help { color: #64748b; font-size: 8pt; margin-top: 7px; }

        /* Business Insight V2: web experience offline, senza dipendenze
           esterne. Le regole print sotto mantengono invariata la stampa A4. */
        :root { --v2-surface: #ffffff; --v2-muted: #64748b; --v2-line: #e2e8f0; }
        body { background: #f8fafc; }
        .v2-app-shell { max-width: 1180px; margin: 0 auto; padding: 24px 28px 56px; }
        .v2-nav { position: sticky; top: 16px; z-index: 5; display: flex; align-items: center; gap: 8px; margin-bottom: 18px; padding: 8px 10px; border: 1px solid var(--v2-line); border-radius: 14px; background: rgba(255,255,255,.92); box-shadow: 0 8px 28px rgba(15,42,94,.08); backdrop-filter: blur(12px); }
        .v2-nav a { color: var(--v2-muted); text-decoration: none; font-size: 9pt; font-weight: 600; padding: 7px 10px; border-radius: 8px; transition: background .2s ease, color .2s ease; }
        .v2-nav a:hover { color: var(--brand-primary); background: var(--brand-secondary); }
        .v2-nav button { border: 1px solid var(--v2-line); border-radius: 8px; background: #fff; color: var(--brand-primary); cursor: pointer; font: inherit; font-size: 8pt; font-weight: 700; padding: 7px 10px; }
        .v2-nav button:hover { background: var(--brand-secondary); }
        {{--
            Step 1 (15/09/2026, correzione Business Insight V2): header
            compatto a 3 colonne (loghi | testo | periodo), colore fisso
            #0C649D con sfumatura verso un azzurro/bianco tenue - non più
            legato a --brand-primary, che resta usato altrove nel documento
            (bottoni, link, eyebrow) ma non deve più determinare il colore
            dell'header, per uniformità del brand Wi-Fire sopra ogni report.
        --}}
        .v2-hero { display: grid; grid-template-columns: auto 1fr auto auto; gap: 14px; align-items: center; margin-bottom: 16px; padding: 10px 20px; border-radius: 12px; color: #fff; background: linear-gradient(90deg, #eaf3fa 0%, #bcdcf2 3%, #3f7fb8 9%, #0C649D 16%); box-shadow: 0 6px 16px rgba(12,100,157,.16); }
        .v2-hero-logos { display: flex; align-items: center; gap: 10px; }
        .v2-hero-logos:empty { display: none; }
        .v2-splash-logo-customer, .v2-splash-logo-wifire { width: 34px; height: 34px; object-fit: contain; margin: 0; border-radius: 6px; background: rgba(255,255,255,.9); padding: 3px; }
        .v2-hero-text { min-width: 0; }
        .v2-hero-kicker { margin: 0 0 3px; font-size: 7.5pt; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; opacity: .8; }
        .v2-hero h1 { font-size: 15pt; margin: 0; line-height: 1.2; overflow-wrap: anywhere; }
        .v2-hero-meta { margin: 3px 0 0; font-size: 9pt; opacity: .85; }
        .v2-hero-period { justify-self: end; text-align: right; font-size: 8pt; font-weight: 600; opacity: .92; white-space: nowrap; }
        .v2-section { scroll-margin-top: 86px; }
        .v2-hardware-value { display:block; font-size:7pt; line-height:1.4; font-weight:400; overflow-wrap:anywhere; }
        .v2-executive { padding: 24px 26px; border: 1px solid var(--v2-line); border-radius: 18px; background: var(--v2-surface); box-shadow: 0 8px 26px rgba(15,42,94,.06); }
        .v2-eyebrow { margin: 0 0 5px; color: var(--brand-primary); font-size: 8pt; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        .v2-lead { max-width: 680px; margin: 4px 0 18px; color: var(--v2-muted); font-size: 10.5pt; }
        .v2-kpi-heading, .v2-block-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 20px 0 6px; }
        .v2-kpi-heading h3, .v2-block-heading h3 { margin: 0; }
        .v2-kpi-heading span, .v2-block-heading span { color: var(--v2-muted); font-size: 8pt; }
        .v2-health-score { max-width: 520px; margin-left: auto; margin-right: auto; }
        .v2-kpi-grid { margin-top: 5px; }
        .v2-kpi-grid .glance-card { min-height: 78px; transition: transform .2s ease, box-shadow .2s ease; }
        .v2-kpi-grid .glance-card:hover { transform: translateY(-2px); box-shadow: 0 6px 14px rgba(15,42,94,.1); }
        {{--
            Correzione Business Insight V2 (Step 6, 15/09/2026, richiesto
            esplicitamente: eliminare il "quadrato dentro il quadrato"):
            .v2-pc-summary viveva sempre dentro un'altra modale/sezione già
            bordata (.v2-modal-section.is-open) - un secondo bordo/sfondo
            qui produceva due riquadri annidati. Restano solo spaziatura e
            titolo, il contenitore visivo unico è quello della modale.
        --}}
        .v2-pc-summary { margin: 4px 0 24px; }
        .v2-pc-summary .v2-block-heading { margin-top: 0; }
        .v2-pc-summary .glance-table { margin-bottom: 2px; }
        .v2-reveal { opacity: 0; transform: translateY(12px); transition: opacity .55s ease, transform .55s ease; }
        .v2-reveal.is-visible { opacity: 1; transform: none; }
        .v2-splash { position: fixed; inset: 0; z-index: 20; display: grid; place-items: center; background: #fff; animation: v2-splash-out .5s .5s ease forwards; pointer-events: none; }
        .v2-splash-inner { text-align: center; color: var(--brand-primary); animation: v2-splash-in .6s ease both; }
        .v2-splash-logo { width: 64px; height: 64px; object-fit: contain; margin-bottom: 12px; }
        .v2-splash-title { font-size: 18pt; font-weight: 800; }
        .v2-splash-period { margin-top: 4px; color: var(--v2-muted); font-size: 10pt; }
        .v2-tutorial-trigger { position: fixed; right: 22px; bottom: 22px; z-index: 40; border: 0; border-radius: 10px; background: var(--brand-primary); color: #fff; cursor: pointer; font: inherit; font-size: 9pt; font-weight: 800; padding: 10px 14px; box-shadow: 0 8px 22px rgba(17,62,168,.28); transition: background .2s ease, transform .2s ease, box-shadow .2s ease; }
        .v2-tutorial-trigger:hover, .v2-tutorial-trigger[aria-pressed="true"] { background: #0f2a5e; transform: translateY(-1px); box-shadow: 0 10px 24px rgba(17,62,168,.34); }
        .v2-nav .v2-tutorial-nav-button[aria-pressed="true"] { background: var(--brand-primary); color: #fff; }
        .v2-tutorial-action { margin: 10px 0 0; padding: 9px 10px; border-left: 3px solid var(--brand-primary); border-radius: 5px; background: var(--brand-secondary); color: #243b67; }
        .v2-tutorial-support { margin-top: 12px; color: var(--v2-muted); font-size: 8.5pt; }
        .v2-tour { position: fixed; left: 50%; bottom: 28px; z-index: 12; width: min(440px, 90vw); transform: translateX(-50%); border: 1px solid #dbe4f0; border-radius: 14px; background: #fff; padding: 18px; box-shadow: 0 14px 40px rgba(15,42,94,.2); }
        .v2-tour h3 { margin: 0 0 5px; color: #171a2b; font-size: 13pt; }
        .v2-tour p { margin: 5px 0; color: #475569; font-size: 9.5pt; }
        .v2-tour-actions { display: flex; justify-content: flex-end; gap: 7px; margin-top: 12px; }
        .v2-tour-actions button { border: 1px solid #dbe4f0; border-radius: 8px; background: #fff; color: #334155; cursor: pointer; padding: 7px 10px; }
        .v2-tour-actions button:nth-child(2) { border-color: var(--brand-primary); background: var(--brand-primary); color: #fff; }
        .v2-tour-target { scroll-margin-top: 110px; }
        .v2-kpi-grid .glance-card, .v2-health-score { position: relative; overflow: hidden; }
        .v2-tutorial-selected { box-shadow: 0 0 0 2px rgba(17,62,168,.26) !important; }
        {{-- Le spiegazioni funzionano SEMPRE, non serve più attivare una
             modalità (richiesto esplicitamente, sprint tutele/tutorial V2,
             11/09/2026) - segnale discreto sempre presente: cursore a
             manina e una leggera evidenziazione al passaggio del mouse,
             niente contorni ovunque. --}}
        [data-insight-key] { cursor: pointer; }
        [data-insight-key]:hover { box-shadow: 0 0 0 1px rgba(17,62,168,.16); }
        {{-- Correzione (15/09/2026, richiesto esplicitamente): niente
             riquadro al passaggio del mouse sui TITOLI (h2/h3/
             .v2-block-heading) che portano data-insight-key - il segnale
             di "cliccabile" resta solo sui dati veri (celle, card, grafici),
             mai su un'intestazione di sezione. --}}
        h1[data-insight-key]:hover, h2[data-insight-key]:hover, h3[data-insight-key]:hover,
        .v2-block-heading[data-insight-key]:hover { box-shadow: none; }
        {{-- Stesso principio anche per lo stato "selezionato" che
             l'Assistente Wi-Fire applica dopo il click (resta acceso finché
             non si chiude il popup, non solo al passaggio del mouse) -
             vedi .v2-tutorial-selected più sotto e showInsight() in
             v2-tutorial.blade.php. --}}
        h1.v2-tutorial-selected, h2.v2-tutorial-selected, h3.v2-tutorial-selected,
        .v2-block-heading.v2-tutorial-selected { box-shadow: none !important; }
        {{--
            Correzione (15/09/2026, richiesto esplicitamente, "va dietro e
            non avanti"): il popup dell'Assistente Wi-Fire aveva z-index 30,
            più basso della modale a schermo intero (.v2-modal-section.is-open,
            z-index 50) da cui oggi può essere aperto (dashboard a riquadri,
            14/09/2026) - risultava nascosto dietro la modale invece che
            sopra. Deve stare sempre sopra qualunque modale aperta.
        --}}
        .v2-insight-popover { position: fixed; z-index: 60; width: min(320px, calc(100vw - 24px)); max-height: calc(100vh - 24px); overflow-y: auto; padding: 14px 16px 13px; border: 1px solid #dbe4f0; border-radius: 12px; background: #fff; color: #334155; box-shadow: 0 14px 36px rgba(15,42,94,.2); }
        .v2-insight-popover.v2-insight-guide { position: fixed; left: 50%; top: 50%; transform: translate(-50%, -50%); width: min(360px, calc(100vw - 32px)); }
        .v2-insight-popover h3 { margin: 0 24px 6px 0; color: #171a2b; font-size: 11pt; }
        .v2-insight-popover p { margin: 5px 0; font-size: 8.8pt; line-height: 1.4; }
        /* Correzione Fase 3 (15/09/2026): il messaggio ora può includere un
           dettaglio specifico per riga/PC separato da una riga vuota
           (vedi showInsight() in v2-tutorial.blade.php) - senza
           pre-line il browser ignorerebbe gli "a capo". */
        .v2-insight-popover [data-insight-message] { white-space: pre-line; }
        .v2-insight-status { display: inline-block; margin: 2px 0 8px; padding: 2px 9px; border-radius: 100px; font-size: 7.5pt; font-weight: 700; letter-spacing: .02em; text-transform: uppercase; }
        .v2-insight-status-ok { background: #e3f5ea; color: #1b7a43; }
        .v2-insight-status-warning { background: #fdf1d8; color: #92620a; }
        .v2-insight-status-critical { background: #fbe4e1; color: #a3241f; }
        .v2-insight-status-info { background: #e8edf9; color: #2a4a9e; }
        .v2-insight-goto { display: inline-block; margin-top: 10px; border: 0; border-radius: 7px; background: var(--brand-primary); color: #fff; cursor: pointer; font: inherit; font-size: 8.3pt; font-weight: 700; padding: 7px 12px; }
        .v2-insight-close { position: absolute; top: 7px; right: 10px; border: 0; background: transparent; color: #64748b; cursor: pointer; font-size: 18pt; line-height: 1; }
        .v2-insight-guide-list { margin: 4px 0 0; padding-left: 18px; font-size: 8.6pt; line-height: 1.55; color: #475569; }
        .v2-insight-guide-list li { margin-bottom: 4px; }
        @keyframes v2-highlight-pulse { 0%, 100% { box-shadow: 0 0 0 0 rgba(17,62,168,0); } 15%, 70% { box-shadow: 0 0 0 3px rgba(17,62,168,.35); } }
        .v2-highlight-target { animation: v2-highlight-pulse 2s ease; }
        tr.v2-highlight-target td { background: #eef4ff; }
        .v2-presence-table tbody tr:hover td { background: #eef4ff !important; }
        .v2-presence-table summary { cursor: pointer; color: var(--brand-primary); font-weight: 700; padding: 7px 10px; transition: color .2s ease; }
        .v2-presence-table summary:hover { color: #0f2a5e; }
        details.v2-user-modal[open] { position: fixed; z-index: 25; top: 7vh; left: 50%; width: min(860px, 92vw); max-height: 86vh; overflow-y: auto; margin: 0; padding: 22px 24px 24px; border: 1px solid #cbd8ea; border-radius: 14px; background: #fff; box-shadow: 0 24px 70px rgba(15,42,94,.28); transform: translateX(-50%); }
        body.v2-user-modal-open::before { content: ''; position: fixed; inset: 0; z-index: 24; background: rgba(15,23,42,.35); }
        details.v2-user-modal[open] > summary { display: block; margin: -4px 40px 14px 0; padding: 0; color: #172033; font-size: 12pt; }
        details.v2-user-modal[open] > summary::before { content: 'Dettaglio utente · '; color: var(--brand-primary); }
        .v2-modal-close { position: absolute; top: 12px; right: 15px; border: 0; background: transparent; color: #64748b; cursor: pointer; font-size: 22pt; line-height: 1; }
        .v2-user-modal[open] table { margin: 12px 0 18px; }
        .chart-row svg rect { transform-box: fill-box; transform-origin: center bottom; animation: v2-bar-in .7s cubic-bezier(.16,1,.3,1) both; }
        .chart-row svg path, .chart-row svg circle { animation: v2-chart-in .8s ease both; }
        .chart-row svg .v2-pie-label { opacity: 0; transition: opacity .25s ease; }
        @keyframes v2-bar-in { from { transform: scaleY(0); opacity: .2; } to { transform: scaleY(1); opacity: 1; } }
        @keyframes v2-chart-in { from { opacity: .1; transform: scale(.92); } to { opacity: 1; transform: none; } }
        .v2-kpi-grid .glance-card::after, .v2-health-score::after { content: ''; position: absolute; inset: 0; transform: translateX(-105%); background: linear-gradient(90deg, transparent, rgba(255,255,255,.32), transparent); animation: v2-shimmer 1.1s .25s ease both; pointer-events: none; }
        @keyframes v2-shimmer { to { transform: translateX(105%); } }
        .v2-kpi-grid .glance-card, .v2-health-score { animation: v2-item-in .55s ease both; }
        body:not(.v2-ready) .v2-kpi-grid .glance-card,
        body:not(.v2-ready) .v2-health-score,
        body:not(.v2-ready) .v2-kpi-grid .glance-card::after,
        body:not(.v2-ready) .chart-row svg rect,
        body:not(.v2-ready) .chart-row svg path,
        body:not(.v2-ready) .chart-row svg circle { animation-play-state: paused; }
        .v2-kpi-grid tr:nth-child(1) td:nth-child(2) .glance-card { animation-delay: .08s; } .v2-kpi-grid tr:nth-child(1) td:nth-child(3) .glance-card { animation-delay: .16s; } .v2-kpi-grid tr:nth-child(1) td:nth-child(4) .glance-card { animation-delay: .24s; } .v2-kpi-grid tr:nth-child(1) td:nth-child(5) .glance-card { animation-delay: .32s; }
        @keyframes v2-item-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        table tbody tr { transition: background .16s ease, transform .16s ease; }
        table tbody tr:hover td { background: #eef4ff !important; }
        .v2-technical-section table, .v2-presence-table, .v2-user-modal table { border: 1px solid #cbd8ea; border-collapse: separate; border-spacing: 0; border-radius: 8px; overflow: hidden; }
        .v2-technical-section table th, .v2-presence-table th, .v2-user-modal th { background: var(--brand-primary); color: #fff; }
        .v2-presence-table td, .v2-user-modal td { border-color: #cbd8ea; }
        .v2-presence-table .presence-user-name { color: #172033; font-weight: 700; }
        .v2-technical-section table tbody tr:nth-child(even) td { background: #f7faff; }
        .v2-technical-section table tbody tr:hover td { background: #eaf2ff !important; }
        .health-table tbody tr:hover td.status-square-1 { background: #6c140d !important; color: #fff !important; }
        .health-table tbody tr:hover td.status-square-2 { background: #b42318 !important; color: #fff !important; }
        .health-table tbody tr:hover td.status-square-3 { background: #c9860a !important; color: #fff !important; }
        .health-table tbody tr:hover td.status-square-4 { background: #f0a521 !important; color: #422006 !important; }
        .health-table tbody tr:hover td.status-square-5 { background: #137a47 !important; color: #fff !important; }
        .health-table tbody tr:hover td.metric-nd { background: #eceef4 !important; color: #383d59 !important; }
        /* Stato PC: priorità massima su zebra, righe pari/dispari e hover. */
        table.health-table td.status-square-1,
        table.health-table tbody tr:nth-child(even) td.status-square-1,
        table.health-table tbody tr:nth-child(odd) td.status-square-1,
        table.health-table tbody tr:hover td.status-square-1 { background: #6c140d !important; color: #fff !important; }
        table.health-table td.status-square-2,
        table.health-table tbody tr:nth-child(even) td.status-square-2,
        table.health-table tbody tr:nth-child(odd) td.status-square-2,
        table.health-table tbody tr:hover td.status-square-2 { background: #b42318 !important; color: #fff !important; }
        table.health-table td.status-square-3,
        table.health-table tbody tr:nth-child(even) td.status-square-3,
        table.health-table tbody tr:nth-child(odd) td.status-square-3,
        table.health-table tbody tr:hover td.status-square-3 { background: #b42318 !important; color: #fff !important; }
        table.health-table td.status-square-4,
        table.health-table tbody tr:nth-child(even) td.status-square-4,
        table.health-table tbody tr:nth-child(odd) td.status-square-4,
        table.health-table tbody tr:hover td.status-square-4 { background: #f0a521 !important; color: #fff !important; }
        table.health-table td.status-square-5,
        table.health-table tbody tr:nth-child(even) td.status-square-5,
        table.health-table tbody tr:nth-child(odd) td.status-square-5,
        table.health-table tbody tr:hover td.status-square-5 { background: #137a47 !important; color: #fff !important; }
        table tbody tr:hover td.metric-ok { background: #e9f8ef !important; color: #0e5c36 !important; }
        table tbody tr:hover td.metric-medium { background: #fff4d9 !important; color: #7a4d00 !important; }
        table tbody tr:hover td.metric-warning { background: #fff4d9 !important; color: #7a4d00 !important; }
        table tbody tr:hover td.metric-critical { background: #ffe8e6 !important; color: #8f1b12 !important; }
        /* Grammatica semantica comune V2: queste regole vincono sempre su
           zebra, hover e stili neutri. La zebra resta quindi riservata alle
           celle senza significato operativo. */
        table.v2-semantic-table td.metric-ok,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-ok,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-ok,
        table.v2-semantic-table tbody tr:hover td.metric-ok,
        table td.metric-ok,
        table tbody tr:nth-child(even) td.metric-ok,
        table tbody tr:nth-child(odd) td.metric-ok,
        table tbody tr:hover td.metric-ok { background: #e9f8ef !important; color: #0e5c36 !important; font-weight: 700; }
        table.v2-semantic-table td.metric-medium,
        table.v2-semantic-table td.metric-warning,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-medium,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-medium,
        table.v2-semantic-table tbody tr:hover td.metric-medium,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-warning,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-warning,
        table.v2-semantic-table tbody tr:hover td.metric-warning,
        table td.metric-medium,
        table td.metric-warning,
        table tbody tr:nth-child(even) td.metric-medium,
        table tbody tr:nth-child(odd) td.metric-medium,
        table tbody tr:hover td.metric-medium,
        table tbody tr:nth-child(even) td.metric-warning,
        table tbody tr:nth-child(odd) td.metric-warning,
        table tbody tr:hover td.metric-warning { background: #fff4d9 !important; color: #7a4d00 !important; font-weight: 700; }
        table.v2-semantic-table td.metric-critical,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-critical,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-critical,
        table.v2-semantic-table tbody tr:hover td.metric-critical,
        table td.metric-critical,
        table tbody tr:nth-child(even) td.metric-critical,
        table tbody tr:nth-child(odd) td.metric-critical,
        table tbody tr:hover td.metric-critical { background: #ffe8e6 !important; color: #8f1b12 !important; font-weight: 700; }
        table.v2-semantic-table td.metric-nd,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-nd,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-nd,
        table.v2-semantic-table tbody tr:hover td.metric-nd,
        table td.metric-nd,
        table tbody tr:nth-child(even) td.metric-nd,
        table tbody tr:nth-child(odd) td.metric-nd,
        table tbody tr:hover td.metric-nd { background: #eceef4 !important; color: #383d59 !important; font-weight: 700; }
        table.v2-semantic-table td.metric-info,
        table.v2-semantic-table tbody tr:nth-child(even) td.metric-info,
        table.v2-semantic-table tbody tr:nth-child(odd) td.metric-info,
        table.v2-semantic-table tbody tr:hover td.metric-info,
        table td.metric-info,
        table tbody tr:nth-child(even) td.metric-info,
        table tbody tr:nth-child(odd) td.metric-info,
        table tbody tr:hover td.metric-info { background: var(--brand-secondary) !important; color: var(--brand-primary) !important; font-weight: 700; }
        table.health-table td.status-nd,
        table.health-table tbody tr:nth-child(even) td.status-nd,
        table.health-table tbody tr:nth-child(odd) td.status-nd,
        table.health-table tbody tr:hover td.status-nd { background: #e5e7eb !important; color: #334155 !important; }
        .v2-unavailable-table td:nth-child(3) { color: #64748b; font-weight: 600; }
        .v2-unavailable-table td:nth-child(4) { color: #7a4d00; font-weight: 700; }
        details[open] > *:not(summary) { animation: v2-detail-in .22s ease both; }
        @keyframes v2-detail-in { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
        .v2-explain-popover { position: fixed; z-index: 60; max-width: 300px; border: 1px solid #dbe4f0; border-radius: 10px; background: #fff; padding: 12px 14px; color: #334155; font-size: 9pt; line-height: 1.45; box-shadow: 0 12px 30px rgba(15,42,94,.2); }
        .exec-card-description { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
        .v2-kpi-heading h3, .v2-block-heading h3 { letter-spacing: .01em; }
        .v2-icon-heading::before { display: inline-block; margin-right: 7px; font-size: .85em; }
        {{-- Icona romboidale rimossa dai titoli h2 (richiesto esplicitamente,
             15/09/2026, "quel coso blu non mi piace") - diventata troppo
             prominente ora che più sezioni (Riepilogo PC + Dettagli tecnici)
             convivono nella stessa modale. Il pallino sugli h3 resta,
             discreto. --}}
        h3.v2-icon-heading::before { content: '•'; color: var(--brand-primary); }
        @keyframes v2-splash-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes v2-splash-out { to { opacity: 0; visibility: hidden; } }
        @media (max-width: 700px) { .v2-app-shell { padding: 14px 12px 40px; } .v2-hero { grid-template-columns: 1fr; } .v2-nav { overflow-x: auto; white-space: nowrap; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: .01ms !important; } }
        @media print {
            .v2-splash, .v2-nav, .v2-tutorial-root, .print-actions, .v2-detail-trigger,
            .pc-print-button, .v2-insight-popover, .no-print, .v2-cell-detail-btn { display: none !important; }
            .v2-app-shell, .document-content { max-width: none; padding: 0; }
            .v2-hero, .v2-executive, .v2-chart-card, .v2-pc-summary, .v2-technical-section { box-shadow: none; break-inside: avoid; }
            .v2-reveal { opacity: 1; transform: none; }
            .chart-row svg rect, .chart-row svg path, .chart-row svg circle { animation: none !important; }
            .chart-block, .v2-presence-table, .health-table { break-inside: auto; }
            tr, td, th { break-inside: avoid; }
            h2, h3 { break-after: avoid-page; }
            details.v2-user-modal[open] { position: static; width: auto; max-height: none; overflow: visible; transform: none; box-shadow: none; }
            body.v2-user-modal-open::before { display: none; }
            footer { margin-top: 18px; }
        }

        /* Dashboard V2 a riquadri (14/09/2026, richiesto esplicitamente:
           "a video non deve più comportarsi come una lunga pagina da
           scorrere" - una piccola web app con riquadri cliccabili che
           aprono un popup grande per sezione). Il contenuto di ogni
           sezione (tabelle, grafici, tutorial) resta esattamente lo
           stesso partial/markup di sempre - qui lo si nasconde solo a
           SCHERMO dentro un contenitore modale, riaperto pari pari in
           stampa: la stampa NON deve mai vedere questa dashboard, solo il
           report lineare completo come prima, quindi ogni regola qui è
           annullata dentro @media print (vedi il blocco @media print
           dedicato più sotto, stesso principio già usato sopra per
           #single-pc-print-area/details.v2-user-modal). */
        .v2-tile-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; margin: 4px 0 26px; }
        /* 3 riquadri o meno visibili (richiesto esplicitamente, 16/09/2026):
           centrati come gruppo alla loro larghezza naturale, non allungati
           su tutta la riga con spazio vuoto a destra - auto-fill in griglia
           forzerebbe comunque ogni colonna a riempire lo spazio disponibile
           anche con pochi elementi, quindi qui si passa a flex. */
        .v2-tile-grid-centered { display: flex; flex-wrap: wrap; justify-content: center; }
        .v2-tile-grid-centered .v2-tile { flex: 0 1 220px; }
        .v2-tile {
            display: flex; flex-direction: column; gap: 8px; text-align: left;
            border: 1px solid var(--v2-line); border-radius: 14px; background: var(--v2-surface);
            box-shadow: 0 6px 18px rgba(15,42,94,.06); padding: 16px 16px 14px; cursor: pointer;
            font: inherit; color: inherit; transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        }
        .v2-tile:hover, .v2-tile:focus-visible { transform: translateY(-3px); box-shadow: 0 12px 26px rgba(15,42,94,.14); border-color: var(--brand-primary); outline: none; }
        .v2-tile-icon { font-size: 20pt; line-height: 1; }
        .v2-tile-title { font-size: 10.5pt; font-weight: 700; color: #171a2b; }
        .v2-tile-caption { font-size: 8pt; color: var(--v2-muted); line-height: 1.4; }
        .v2-tile-status { align-self: flex-start; margin-top: auto; padding: 3px 10px; border-radius: 100px; font-size: 7.4pt; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; }
        .v2-tile-status-ok { background: #e3f5ea; color: #1b7a43; }
        .v2-tile-status-warning { background: #fdf1d8; color: #92620a; }
        .v2-tile-status-critical { background: #fbe4e1; color: #a3241f; }
        .v2-tile-status-info { background: #e8edf9; color: #2a4a9e; }

        /* Contenitore modale: nascosto a schermo finché non riceve
           .is-open (aggiunta/tolta da JS, vedi script in fondo alla
           pagina) - la stessa identica sezione, invariata dentro. */
        .v2-modal-section { display: none; }
        .v2-modal-section.is-open {
            display: block; position: fixed; z-index: 50; inset: 4vh 4vw;
            overflow-y: auto; border-radius: 16px; background: var(--v2-surface);
            box-shadow: 0 30px 80px rgba(15,23,42,.32); padding: 26px 30px 30px;
        }
        .v2-modal-backdrop { display: none; }
        .v2-modal-backdrop.is-open { display: block; position: fixed; z-index: 45; inset: 0; background: rgba(15,23,42,.4); }
        .v2-modal-close-bar { display: flex; justify-content: flex-end; margin-bottom: 6px; }
        .v2-modal-close-bar button { border: 0; background: transparent; color: #64748b; cursor: pointer; font-size: 22pt; line-height: 1; }
        body.v2-modal-open { overflow: hidden; }
        @media (max-width: 700px) { .v2-modal-section.is-open { inset: 2vh 3vw; padding: 18px 16px 20px; } }

        @media print {
            /* La dashboard non deve mai comparire in stampa - solo il
               report lineare, esattamente come prima di questo cambio. */
            .v2-tile-grid, .v2-modal-backdrop, .v2-modal-close-bar { display: none !important; }
            .v2-modal-section {
                display: block !important; position: static !important; inset: auto !important;
                overflow: visible !important; box-shadow: none !important; padding: 0 !important;
            }
            body.v2-modal-open { overflow: visible !important; }
        }

        @media screen {
            body { margin: 0; padding: 0 0 40px; }
        }
        @media print {
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { margin: 0; padding: 0; }
            .no-print { display: none !important; }
            h2, h3 { break-after: avoid-page; }
            table, .chart-block { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="v2-splash no-print" aria-hidden="true">
        <div class="v2-splash-inner">
            <img class="v2-splash-logo" src="{{ $branding['logo_data_uri'] ?? asset('images/wifire-logo.png') }}" alt="">
            <div class="v2-splash-title">Business Insight</div>
            <div class="v2-splash-period">{{ ucfirst($report->period_start->translatedFormat('F Y')) }}</div>
        </div>
    </div>
    <div class="v2-app-shell">
        @php
            // Visibilità dei riquadri (richiesto esplicitamente, 16/09/2026)
            // - calcolata QUI, prima della barra di navigazione .v2-nav che
            // ne usa un sottoinsieme (Confronto/Trend/Dettagli), non più
            // giù insieme alla griglia dei tile: la stessa variabile serve
            // a entrambi i punti, non va duplicata né disallineata.
            $detailsEnabled = $sectionsConfig['details'] ?? true;
            $safetyEnabled = $sectionsConfig['security'] ?? true;
            $monthlyComparisonData = $analyticsSections['monthly_comparison'] ?? null;
            $comparisonEnabled = ($sectionsConfig['monthly_comparison'] ?? true) && is_array($monthlyComparisonData) && $monthlyComparisonData !== [];
            $historicalTrendData = $analyticsSections['historical_trend'] ?? null;
            $trendEnabled = ($sectionsConfig['historical_trend'] ?? true) && is_array($historicalTrendData) && $historicalTrendData !== [];
            $notesEnabled = $sectionsConfig['notes'] ?? true;
        @endphp
        <nav class="v2-nav no-print" aria-label="Navigazione Business Insight">
            <a href="#overview">Panoramica</a>
            @if ($comparisonEnabled)<a href="#modal-comparison" data-v2-modal-open="modal-comparison">Confronto</a>@endif
            @if ($trendEnabled)<a href="#modal-trend" data-v2-modal-open="modal-trend">Trend</a>@endif
            @if ($detailsEnabled)<a href="#modal-details" data-v2-modal-open="modal-details">Dettagli</a>@endif
            <button type="button" class="v2-tutorial-nav-button" data-tutorial-open>Tutorial</button>
        </nav>
    <main class="document-content">
        @php
            $branding = $branding ?? [];
        @endphp
        @include('monitoring-reports.partials.v2.hero', ['branding' => $branding, 'report' => $report, 'text' => $text ?? null])

        {{--
            Correzione Business Insight V2 (15/09/2026, richiesto
            esplicitamente): il Digital Health Score deve essere la prima
            cosa visibile dopo l'intestazione, sopra ai riquadri cliccabili
            - non più sotto di essi.
        --}}
        @include('monitoring-reports.partials.v2.executive-overview', ['dashboard' => $dashboard ?? null, 'executiveSummary' => $executiveSummary ?? [], 'text' => $text ?? null])

        @php
            $glance = $report->pc_status_summary ?? ['total' => 0, 'ok' => 0, 'medium' => 0, 'critical' => 0, 'nd' => 0];
            // Fase 2 "Attività utenti disattivabile" (14/09/2026): stessa
            // configurazione a sezioni già usata dalla pipeline Analytics
            // (BusinessInsightDocumentRenderer::compose() la risolve una
            // volta sola e la passa qui) - di default attiva se non
            // configurata diversamente, mai una scelta cablata nel codice.
            $digitalActivityEnabled = ($sectionsConfig ?? [])['digital_activity'] ?? true;
        @endphp

        {{-- Dashboard a riquadri (solo schermo - vedi @media print sopra):
             ogni riquadro apre la sezione corrispondente dentro una modal
             grande. Il contenuto delle sezioni sotto è IDENTICO a prima,
             solo racchiuso in un contenitore .v2-modal-section invece che
             mostrato in linea nella pagina. --}}
        {{--
            Correzione Business Insight V2 (Step 3/4/5, 15/09/2026,
            richiesto esplicitamente): "Salute infrastruttura" non è più un
            riquadro a sé - il suo contenuto (Riepilogo PC, distribuzione
            stati) è confluito dentro "Dettagli tecnici" (vedi modal-details
            sotto). Safety Scanner ha ora un riquadro/modale autonomi
            (modal-safety), separati da Dettagli tecnici. Ordine dei
            riquadri fissato come richiesto: Dettagli tecnici, Attività PC,
            Safety Scanner, Confronto mensile, Trend storico, Note e
            disclaimer.

            Spostata SOPRA (richiesto esplicitamente, 15/09/2026): i
            riquadri cliccabili devono essere la prima cosa visibile dopo
            l'intestazione, non in fondo dopo Digital Health Score/KPI -
            "i quadrati devono andare sopra". L'Executive Dashboard (Digital
            Health Score, KPI, scorecard) resta invariata, solo più in
            basso nella pagina.
        --}}
        @php
            // Le variabili di visibilità sono già calcolate più sopra,
            // prima della barra .v2-nav (che ne usa un sottoinsieme) - qui
            // resta solo il conteggio per la griglia centrata. Se sono 3 o
            // meno visibili, centrati invece che allineati a sinistra con
            // spazio vuoto a destra (richiesto esplicitamente).
            $visibleTileCount = collect([$detailsEnabled, $digitalActivityEnabled, $safetyEnabled, $comparisonEnabled, $trendEnabled, $notesEnabled])->filter()->count();
        @endphp
        <section class="v2-tile-grid no-print{{ $visibleTileCount <= 3 ? ' v2-tile-grid-centered' : '' }}" aria-label="Sezioni del report">
            @if ($detailsEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-details">
                    <span class="v2-tile-icon">🧾</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.details.title') ?? 'Dettagli tecnici' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.details.caption') ?? 'Salute infrastruttura, tabella PC ed eventi Windows' }}</span>
                    <span class="v2-tile-status v2-tile-status-{{ ($glance['critical'] ?? 0) > 0 ? 'critical' : ((($glance['medium'] ?? 0) > 0 || ($glance['nd'] ?? 0) > 0) ? 'warning' : 'ok') }}">{{ $glance['total'] ?? 0 }} PC monitorati</span>
                </button>
            @endif
            @if ($digitalActivityEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-activity">
                    <span class="v2-tile-icon">📊</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.activity.title') ?? 'Attività PC' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.activity.caption') ?? 'Attività digitale rilevata per postazione' }}</span>
                    <span class="v2-tile-status v2-tile-status-info">Andamento periodo</span>
                </button>
            @endif
            @if ($safetyEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-safety">
                    <span class="v2-tile-icon">🛡️</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.safety.title') ?? 'Safety Scanner' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.safety.caption') ?? 'Controlli di sicurezza periodici sulle postazioni' }}</span>
                    <span class="v2-tile-status v2-tile-status-{{ collect($report->security_scan_summary ?? [])->contains(fn ($day) => ! ($day['all_clean'] ?? true)) ? 'critical' : 'ok' }}">Sicurezza</span>
                </button>
            @endif
            @if ($comparisonEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-comparison">
                    <span class="v2-tile-icon">🔁</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.comparison.title') ?? 'Confronto mensile' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.comparison.caption') ?? 'Cosa è cambiato rispetto al mese precedente' }}</span>
                    <span class="v2-tile-status v2-tile-status-info">Confronto</span>
                </button>
            @endif
            @if ($trendEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-trend">
                    <span class="v2-tile-icon">📈</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.trend.title') ?? 'Trend storico' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.trend.caption') ?? 'Andamento nel tempo degli indicatori' }}</span>
                    <span class="v2-tile-status v2-tile-status-info">Storico</span>
                </button>
            @endif
            @if ($notesEnabled)
                <button type="button" class="v2-tile" data-v2-modal-open="modal-notes">
                    <span class="v2-tile-icon">📄</span>
                    <span class="v2-tile-title">{{ ($text ?? null)?->resolve('tiles.notes.title') ?? 'Note e disclaimer' }}</span>
                    <span class="v2-tile-caption">{{ ($text ?? null)?->resolve('tiles.notes.caption') ?? 'Come interpretare i dati di questo report' }}</span>
                    <span class="v2-tile-status v2-tile-status-info">Informativo</span>
                </button>
            @endif
        </section>
        <div class="v2-modal-backdrop no-print" data-v2-modal-backdrop></div>

        {{--
            Correzione Business Insight V2 (Step 4, 15/09/2026, richiesto
            esplicitamente): "Salute infrastruttura" (Riepilogo PC + torta
            di stato) non è più una modale a sé - confluisce in cima a
            "Dettagli tecnici", stesso contenuto di sempre, solo spostato.
            .v2-pc-summary non ha più un proprio bordo/sfondo (Step 6,
            "quadrato dentro il quadrato"): il contenitore visivo è già la
            modale stessa, non serve un secondo riquadro annidato dentro.
        --}}
        @if ($detailsEnabled)
        <div id="modal-details" class="v2-modal-section v2-section" data-v2-modal>
            <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
            @if (($glance['total'] ?? 0) > 0)
                <section class="v2-pc-summary v2-reveal" data-tutorial-point>
                    <div class="v2-block-heading" data-insight-key="pc_summary" data-insight-value="Riepilogo PC"><h2>Riepilogo PC</h2><span>Composizione tecnica del parco monitorato</span></div>
                    <table class="glance-table">
                        <tr>
                            <td style="width:20%"><div class="glance-card glance-total" data-insight-key="pc_total" data-insight-value="{{ $glance['total'] }}"><span class="num">{{ $glance['total'] }}</span><span class="lbl">PC monitorati</span></div></td>
                            <td style="width:20%"><div class="glance-card glance-ok" data-insight-key="pc_perfect" data-insight-value="{{ $glance['ok'] }}"><span class="num">{{ $glance['ok'] }}</span><span class="lbl">Normale</span></div></td>
                            <td style="width:20%"><div class="glance-card glance-medium" data-insight-key="pc_good" data-insight-value="{{ $glance['medium'] }}"><span class="num">{{ $glance['medium'] }}</span><span class="lbl">Buono</span></div></td>
                            <td style="width:20%"><div class="glance-card glance-critical" data-insight-key="pc_critical" data-insight-value="{{ $glance['critical'] }}"><span class="num">{{ $glance['critical'] }}</span><span class="lbl">Critico</span></div></td>
                            <td style="width:20%"><div class="glance-card glance-nd" data-insight-key="pc_without_data" data-insight-value="{{ $glance['nd'] }}" data-insight-severity="{{ ($glance['nd'] ?? 0) > 0 ? 'warning' : 'ok' }}"><span class="num">{{ $glance['nd'] }}</span><span class="lbl">N/D</span></div></td>
                        </tr>
                    </table>
                </section>
            @endif
            <div class="chart-block v2-reveal" data-v2-animate="chart">
                <table class="chart-row">
                    <tr>
                        <td>@include('monitoring-reports.partials.status-pie-chart', ['summary' => $report->pc_status_summary])</td>
                    </tr>
                </table>
            </div>
            @include('monitoring-reports.partials.v2.technical-tables', ['report' => $report])
        </div>
        @endif

        {{--
            Correzione Business Insight V2 (Step 5, 15/09/2026, richiesto
            esplicitamente): Safety Scanner ora ha una modale/riquadro
            autonomi, non più incluso dentro v2-technical-sections.
        --}}
        @if ($safetyEnabled)
        <div id="modal-safety" class="v2-modal-section v2-section" data-v2-modal>
            <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
            @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
        </div>
        @endif

        @if ($digitalActivityEnabled)
            <div id="modal-activity" class="v2-modal-section v2-section" data-v2-modal>
                <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
                <div class="chart-block v2-reveal" data-v2-animate="chart">
                    <table class="chart-row">
                        <tr>
                            <td>@include('monitoring-reports.partials.activity-histogram-chart', ['summary' => $report->activity_summary])</td>
                        </tr>
                    </table>
                </div>
                @include('monitoring-reports.partials.presence-by-user', ['presence' => $report->presence_summary ?? [], 'text' => $text ?? null])
            </div>
        @endif

        @if ($comparisonEnabled)
        <div id="modal-comparison" class="v2-modal-section v2-section" data-v2-modal>
            <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
            @include('monitoring-reports.partials.monthly-comparison', ['comparison' => $monthlyComparisonData])
        </div>
        @endif

        @if ($trendEnabled)
        <div id="modal-trend" class="v2-modal-section v2-section" data-v2-modal>
            <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
            @include('monitoring-reports.partials.historical-trend', ['trend' => $historicalTrendData])
        </div>
        @endif

        @if ($notesEnabled)
        <div id="modal-notes" class="v2-modal-section v2-section" data-v2-modal>
            <div class="v2-modal-close-bar no-print"><button type="button" data-v2-modal-close aria-label="Chiudi">×</button></div>
            @include('monitoring-reports.partials.v2-conclusion', ['dashboard' => $dashboard ?? [], 'executiveSummary' => $executiveSummary ?? [], 'text' => $text ?? null, 'branding' => $branding ?? []])
        </div>
        @endif

        <footer>
            Wi-Fire Panel · Report di monitoraggio per {{ ($branding['display_name'] ?? null) ?: $report->customer->name }}
            <span class="confidential">{{ $branding['footer_text'] ?? 'Documento riservato, uso esclusivo del destinatario' }}</span>
            {{-- Il Disclaimer del Branding Manager (se il cliente ne ha
                 valorizzato uno proprio) è confluito nella sezione "Nota
                 sull'interpretazione dei dati" sopra, invece che ripetuto
                 qui in fondo - stesso testo, un solo posto (richiesto
                 esplicitamente: "Non creare duplicati inutili"). Qui restano
                 solo i contatti. --}}
            @if (($branding['contact_phone'] ?? null) || ($branding['contact_email'] ?? null) || ($branding['website'] ?? null))
                <div style="margin-top: 4px;">
                    {{ collect([$branding['contact_phone'] ?? null, $branding['contact_email'] ?? null, $branding['website'] ?? null])->filter()->implode(' · ') }}
                </div>
            @endif
        </footer>
    </main>

    <div class="print-actions no-print">
        <button type="button" class="print-button" onclick="window.print()">Stampa / Salva come PDF</button>
        {{-- Stampa solo quello che si vede (righe riassuntive, dettagli
             chiusi) - richiesto esplicitamente: il pulsante principale non
             deve più aprire per forza tutti i dettagli di ogni utente in
             "Presenze per utente" (report enorme). Chi vuole davvero tutto
             (incluse le tabelle di dettaglio) usa questo, a parte. --}}
        <button type="button" class="print-button" onclick="printFullReport()">Stampa tutto (con i dettagli)</button>
        <p class="print-help">Attiva “Grafica di sfondo” e disattiva “Intestazioni e piè di pagina”.</p>
    </div>
    </div>

    <div id="single-pc-print-area"></div>
    @include('monitoring-reports.partials.v2-tutorial')
    <script>
        // Dashboard a riquadri (14/09/2026): apre/chiude le .v2-modal-section
        // esistenti già nel DOM (contenuto invariato, solo racchiuso in un
        // contenitore nascosto di default via CSS) - stesso principio già
        // usato da details.v2-user-modal per la modal della singola persona,
        // ma qui su <div> semplici perché i blocchi da racchiudere sono
        // sezioni intere già esistenti, non nativamente <details>.
        (function () {
            var backdrop = document.querySelector('[data-v2-modal-backdrop]');

            function openModal(id) {
                var modal = document.getElementById(id);
                if (!modal || !modal.classList.contains('v2-modal-section')) return;
                modal.classList.add('is-open');
                if (backdrop) backdrop.classList.add('is-open');
                document.body.classList.add('v2-modal-open');
            }

            function closeModal(modal) {
                modal.classList.remove('is-open');
                var stillOpen = document.querySelector('.v2-modal-section.is-open');
                if (!stillOpen) {
                    if (backdrop) backdrop.classList.remove('is-open');
                    document.body.classList.remove('v2-modal-open');
                }
            }

            function closeAllModals() {
                document.querySelectorAll('.v2-modal-section.is-open').forEach(closeModal);
            }

            document.addEventListener('click', function (event) {
                var opener = event.target.closest('[data-v2-modal-open]');
                if (opener) {
                    event.preventDefault();
                    openModal(opener.getAttribute('data-v2-modal-open'));
                    return;
                }
                var closer = event.target.closest('[data-v2-modal-close]');
                if (closer) {
                    var modal = closer.closest('.v2-modal-section');
                    if (modal) closeModal(modal);
                    return;
                }
                if (event.target === backdrop) {
                    closeAllModals();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') closeAllModals();
            });

            {{--
                Correzione Business Insight V2 (Step 5/8, 15/09/2026,
                richiesto esplicitamente): "Vai al dettaglio" dell'Assistente
                Wi-Fire (v2-tutorial.blade.php) deve aprire la modale
                corretta PRIMA di scorrere fino all'elemento, altrimenti un
                target dentro una .v2-modal-section chiusa (display:none)
                resta invisibile anche dopo lo scroll. Funzione globale
                minimale, riusa la stessa openModal() di sopra - nessuna
                logica duplicata.
            --}}
            window.v2OpenModalContaining = function (selectorOrElement) {
                var el = typeof selectorOrElement === 'string' ? document.querySelector(selectorOrElement) : selectorOrElement;
                if (!el) return;
                var modal = el.closest('.v2-modal-section');
                if (modal) openModal(modal.id);
            };
        }());

        window.v2BootQueue = window.v2BootQueue || [];
        window.v2NumberQueue = window.v2NumberQueue || [];
        (function () {
            document.querySelectorAll('.v2-kpi-grid .num, .v2-health-score-number').forEach(function (number) {
                var raw = number.textContent.trim(), match = raw.match(/-?\d+(?:[.,]\d+)?/);
                if (!match) return;
                number.dataset.v2Original = raw;
                number.textContent = '0' + raw.slice(match[0].length);
            });
        }());
        (function () {
            document.querySelectorAll('h2,h3').forEach(function (heading) { heading.classList.add('v2-icon-heading'); });
        }());
        (function () {
            function ease(progress) { return 1 - Math.pow(1 - progress, 3); }
            function point(angle, radius) { var radians = angle * Math.PI / 180; return [100 + radius * Math.cos(radians), 100 + radius * Math.sin(radians)]; }
            function piePath(start, end, radius) {
                var first = point(start, radius), last = point(end, radius), largeArc = (end - start) > 180 ? 1 : 0;
                return 'M 100,100 L ' + first[0] + ',' + first[1] + ' A ' + radius + ',' + radius + ' 0 ' + largeArc + ' 1 ' + last[0] + ',' + last[1] + ' Z';
            }
            function animateCharts(container) {
                container.querySelectorAll('.chart-row svg path[data-pie-start]').forEach(function (slice, index) {
                    var start = parseFloat(slice.dataset.pieStart), end = parseFloat(slice.dataset.pieEnd), started = performance.now();
                    function draw(now) { var progress = Math.min((now - started) / 850, 1), current = start + (end - start) * ease(progress); slice.setAttribute('d', piePath(start, current, 90)); if (progress < 1) requestAnimationFrame(draw); }
                    slice.setAttribute('d', piePath(start, start, 90)); requestAnimationFrame(draw);
                });
                container.querySelectorAll('.chart-row svg .v2-pie-label').forEach(function (label, index) { setTimeout(function () { label.style.opacity = '1'; }, 650 + index * 90); });
                container.querySelectorAll('.chart-row svg .v2-pie-full').forEach(function (circle) { circle.style.stroke = circle.getAttribute('fill'); circle.style.strokeWidth = '180'; circle.style.strokeDasharray = '565'; circle.style.strokeDashoffset = '565'; circle.style.transform = 'rotate(-90deg)'; circle.style.transformOrigin = 'center'; requestAnimationFrame(function () { circle.style.transition = 'stroke-dashoffset .85s cubic-bezier(.16,1,.3,1)'; circle.style.strokeDashoffset = '0'; }); });
                container.querySelectorAll('.chart-row svg rect').forEach(function (bar) { bar.style.transformOrigin = 'center bottom'; bar.style.transform = 'scaleY(0)'; var started = performance.now(); function grow(now) { var progress = Math.min((now - started) / 700, 1); bar.style.transform = 'scaleY(' + ease(progress) + ')'; if (progress < 1) requestAnimationFrame(grow); } requestAnimationFrame(grow); });
                container.querySelectorAll('.chart-row svg .v2-chart-number').forEach(function (number) { var target = parseFloat(number.dataset.target || '0'), started = performance.now(); function count(now) { var progress = Math.min((now - started) / 700, 1); number.textContent = String(Math.round(target * ease(progress))); if (progress < 1) requestAnimationFrame(count); } number.textContent = '0'; requestAnimationFrame(count); });
            }
            window.v2BootQueue.push(function () {
                var chartObserver = new IntersectionObserver(function (entries, observer) { entries.forEach(function (entry) { if (entry.isIntersecting) { animateCharts(entry.target); observer.unobserve(entry.target); } }); }, { threshold: .2 });
                document.querySelectorAll('[data-v2-animate="chart"]').forEach(function (chart) { chartObserver.observe(chart); });
            });
        }());
        (function () {
            function animateNumber(element) {
                var raw = element.dataset.v2Original || element.textContent.trim(), match = raw.match(/-?\d+(?:[.,]\d+)?/); if (!match) return;
                var value = parseFloat(match[0].replace(',', '.')); if (!isFinite(value) || value === 0) return;
                var suffix = raw.slice(match[0].length), start = performance.now();
                function frame(now) { var progress = Math.min((now - start) / 1400, 1), eased = 0.5 - Math.cos(progress * Math.PI) / 2; element.textContent = (Number.isInteger(value) ? Math.round(value * eased) : (value * eased).toFixed(1)) + suffix; if (progress < 1) requestAnimationFrame(frame); }
                element.textContent = '0' + suffix; requestAnimationFrame(frame);
            }
            window.v2NumberQueue.push(function () {
                var numberObserver = new IntersectionObserver(function (entries, observer) { entries.forEach(function (entry) { if (entry.isIntersecting) { animateNumber(entry.target); observer.unobserve(entry.target); } }); }, { threshold: .5 });
                document.querySelectorAll('.v2-kpi-grid .num, .v2-health-score-number').forEach(function (number) { numberObserver.observe(number); });
            });
        }());
        // "Stampa questo PC" (bottone dentro ogni <details> di
        // partials/presence-by-user.blade.php): copia SOLO la tabella di
        // quel PC in #single-pc-print-area (figlio diretto di <body>,
        // altrimenti vuoto) e stampa - vedi il CSS "body.printing-single-
        // pc" più sopra per il perché non si nasconde direttamente
        // l'antenato del blocco originale. Nessun link, nessun file
        // generato sul server: solo la stampa del browser, ristretta.
        function printPresencePc(button) {
            var details = button.closest('details');
            var table = details.querySelector('table');
            var pcName = details.dataset.user || details.dataset.pc || '';
            var area = document.getElementById('single-pc-print-area');
            area.innerHTML = '<h2>' + pcName.replace(/&/g, '&amp;').replace(/</g, '&lt;') + ' — dettaglio presenze</h2>' + table.outerHTML;
            document.body.classList.add('printing-single-pc');
            window.print();
        }
        function closeUserDetail(button) {
            var details = button.closest('details.v2-user-modal');
            if (details) details.open = false;
            document.body.classList.remove('v2-user-modal-open');
        }
        document.querySelectorAll('details.v2-user-modal').forEach(function (details) {
            details.addEventListener('toggle', function () { document.body.classList.toggle('v2-user-modal-open', details.open); });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            var open = document.querySelector('details.v2-user-modal[open]');
            if (open) closeUserDetail(open.querySelector('.v2-modal-close'));
        });
        window.addEventListener('afterprint', function () {
            document.body.classList.remove('printing-single-pc');
        });

        // La stampa deve ricevere lo stato finale anche se l'utente stampa
        // prima che il contatore o il grafico siano entrati nel viewport.
        (function () {
            function point(angle, radius) { var radians = angle * Math.PI / 180; return [100 + radius * Math.cos(radians), 100 + radius * Math.sin(radians)]; }
            function piePath(start, end, radius) {
                var first = point(start, radius), last = point(end, radius), largeArc = (end - start) > 180 ? 1 : 0;
                return 'M 100,100 L ' + first[0] + ',' + first[1] + ' A ' + radius + ',' + radius + ' 0 ' + largeArc + ' 1 ' + last[0] + ',' + last[1] + ' Z';
            }
            function completeChartsForPrint() {
                document.querySelectorAll('.chart-row svg path[data-pie-start]').forEach(function (slice) {
                    slice.setAttribute('d', piePath(parseFloat(slice.dataset.pieStart), parseFloat(slice.dataset.pieEnd), 90));
                    slice.style.opacity = '1';
                });
                document.querySelectorAll('.chart-row svg .v2-pie-full').forEach(function (circle) {
                    circle.style.stroke = circle.getAttribute('fill');
                    circle.style.strokeWidth = '180';
                    circle.style.strokeDasharray = '565';
                    circle.style.strokeDashoffset = '0';
                    circle.style.transform = 'rotate(-90deg)';
                    circle.style.transformOrigin = 'center';
                });
                document.querySelectorAll('.chart-row svg .v2-pie-label').forEach(function (label) { label.style.opacity = '1'; });
                document.querySelectorAll('.chart-row svg rect').forEach(function (bar) { bar.style.transform = 'scaleY(1)'; bar.style.opacity = '1'; });
                document.querySelectorAll('.chart-row svg .v2-chart-number').forEach(function (number) { number.textContent = number.dataset.target || '0'; });
                document.querySelectorAll('.v2-kpi-grid .num, .v2-health-score-number').forEach(function (number) {
                    if (number.dataset.v2Original) number.textContent = number.dataset.v2Original;
                });
            }
            window.addEventListener('beforeprint', completeChartsForPrint);
        }());

        window.v2BootQueue.push(function () {
            var elements = document.querySelectorAll('.v2-reveal');
            if (!('IntersectionObserver' in window)) { elements.forEach(function (element) { element.classList.add('is-visible'); }); return; }
            var observer = new IntersectionObserver(function (entries) { entries.forEach(function (entry) { if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target); } }); }, { threshold: .08 });
            elements.forEach(function (element) { observer.observe(element); });
        });

        (function () {
            var splash = document.querySelector('.v2-splash');
            var booted = false;
            function bootBusinessInsightAnimations() {
                if (booted) return;
                booted = true;
                document.body.classList.add('v2-ready');
                (window.v2BootQueue || []).forEach(function (start) { start(); });
                window.setTimeout(function () {
                    (window.v2NumberQueue || []).forEach(function (start) { start(); });
                }, 1000);
            }
            if (splash) {
                splash.addEventListener('animationend', bootBusinessInsightAnimations, { once: true });
                window.setTimeout(bootBusinessInsightAnimations, 1300);
            } else {
                bootBusinessInsightAnimations();
            }
        }());

        // "Stampa tutto" (bottone a parte, richiesto esplicitamente): ogni
        // <details> chiusa deve uscire per intero, non solo la riga "Vedi
        // il dettaglio completo" - altrimenti in PDF sembra vuota
        // (segnalato). Un CSS "display: block !important" sul figlio NON
        // basta: Chrome nasconde il contenuto di <details> chiusa con un
        // meccanismo interno che quella regola non scavalca (verificato
        // per davvero). Unico modo affidabile: aprirle sul serio prima di
        // stampare, e richiuderle esattamente come erano dopo.
        //
        // Il pulsante PRINCIPALE ("Stampa / Salva come PDF") NON fa più
        // questo - stampa solo quello che si vede a schermo (righe
        // riassuntive, dettagli chiusi): un report con decine di utenti
        // apriva TUTTI i dettagli anche quando serviva solo il riepilogo,
        // richiesto esplicitamente di separare le due cose.
        var detailsOpenBeforeFullPrint = null;
        function printFullReport() {
            document.body.classList.add('printing-full-detail');
            window.print();
        }
        window.addEventListener('beforeprint', function () {
            if (!document.body.classList.contains('printing-full-detail')) {
                return;
            }
            var all = document.querySelectorAll('details');
            detailsOpenBeforeFullPrint = Array.prototype.map.call(all, function (d) { return d.open; });
            Array.prototype.forEach.call(all, function (d) { d.open = true; });
        });
        window.addEventListener('afterprint', function () {
            document.body.classList.remove('printing-full-detail');
            if (detailsOpenBeforeFullPrint === null) {
                return;
            }
            var all = document.querySelectorAll('details');
            Array.prototype.forEach.call(all, function (d, i) { d.open = detailsOpenBeforeFullPrint[i] ?? false; });
            detailsOpenBeforeFullPrint = null;
        });
    </script>
</body>
</html>
