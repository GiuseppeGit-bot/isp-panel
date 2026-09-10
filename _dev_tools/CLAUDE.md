# ISP Platform / Wi-Fire Panel - Linee Guida per Claude Code

## Stack Tecnologico
- **Backend**: PHP 8.2+, Laravel 12.0, Eloquent ORM
- **Frontend**: Blade, Tailwind CSS, Alpine.js, FullCalendar 6.x, Vite
- **Database**: PostgreSQL / MySQL (App DB) + Firebird Embedded (`.fdb` Danea) + FreeRadius (Read-only DB)
- **Pacchetti Core**: `spatie/laravel-permission`, `barryvdh/laravel-dompdf`

---

## Regole Architetturali Fondamentali
1. **Customer-Centric**: `Customer` -> `CustomerSite` (gerarchico con `parent_id`) -> `SiteAssignment` / `AssetAssignment`.
2. **State Machine Provisioning**:
   - Stati: `pending` -> `validating` -> `provisioning` -> `active` (gestione `suspended`, `released`, `error`).
   - Registrare sempre le transizioni in `provisioning_status_histories`.
3. **Integrazione Danea (Firebird)**:
   - Usa la connessione `firebird` definita in `config/database.php` via PDO `fbclient.dll`.
   - Modello di sync asincrono tramite `DaneaImportCustomersJob` e `DaneaEasyfattCustomerImporter`.
4. **FreeRadius & Zabbix**:
   - Connessioni **STRETTAMENTE READ-ONLY**. Nessuna scrittura su apparati di rete o database Radius.
5. **Evoluzione Conservativa**:
   - Non rifattorizzare codice funzionante senza richiesta esplicita.
   - Non modificare nomi di tabelle/colonne DB esistenti.
   - Ogni task deve mantenere backward compatibility.

---

## Standard di Sicurezza Informatica
- Validazione rigorosa di tutti gli input tramite Form Requests dedicati (`app/Http/Requests`).
- Tutte le rotte operative protette con middleware di autorizzazione (Spatie: `permission:...` o `role:...`).
- Sanitizzazione dell'output in Blade (`{{ }}`) e sanitizzazione esplicita dei payload in `activity_events`.
- Nessun dato sensibile o credenziale di rete registrato in chiaro nei log applicativi.

---

## Comandi Utili per Claude
- **Esegui migrazioni**: `php artisan migrate`
- **Linting**: `./vendor/bin/pint`
- **Analisi Statica**: `./vendor/bin/phpstan analyse`
- **Security Audit**: `php artisan enlightn`
- **Build Frontend**: `npm run build`
- **Test Danea**: `php artisan danea:test`


## Gestione Ambienti (Dev vs Prod)
- **Zero Hardcoding:** Utilizzare rigorosamente la funzione `env()` per qualsiasi URL, percorso file, IP o credenziale di rete.
- **Danea OS Compatibility:** Strutturare la connessione PDO a Firebird considerando che in produzione l'ambiente girerà su container Linux. Non fare affidamento esclusivo su path Windows (`C:\...`) o librerie `.dll`, ma predisporre le variabili per percorsi assoluti Unix e client `.so`.
- **Mocking in Local:** Se `APP_ENV=local`, i controller `ZabbixController`, `FreeRadiusController` e `ClientsTechnicalCheckController` devono restituire payload fittizi validi (Mocking) per permettere lo sviluppo fluido dei template frontend (Alpine/Tailwind) senza connessione all'infrastruttura reale.
- **Docker First:** Qualsiasi pacchetto di sistema necessario (es. client DB, estensioni PHP) deve essere aggiunto obbligatoriamente al `docker/php/Dockerfile`.