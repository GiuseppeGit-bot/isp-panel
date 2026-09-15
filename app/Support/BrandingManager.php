<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Primo modulo del "Business Insight Engine" consolidato (piano
 * architetturale del 10/09/2026): identità grafica e aziendale del
 * report, per cliente - prima inesistente, ogni cliente riceveva lo
 * stesso logo/colori Wi-Fire. Non tocca contenuti, workflow o formule
 * (Content/Formula/Variable Manager restano separati, come richiesto
 * esplicitamente) - si occupa SOLO della parte grafica.
 *
 * Ogni valore ha un ripiego (i colori/il logo/il footer di Wi-Fire): un
 * cliente senza nulla di personalizzato produce lo STESSO documento di
 * prima di questo modulo, zero regressioni.
 *
 * Il logo viene sempre incorporato come data URI (base64) nell'HTML -
 * mai un `<img src="...">` che punta a un file esterno: il documento
 * finale (report HTML allegato all'email) deve restare completamente
 * autonomo, apribile anche senza connessione al gestionale.
 */
class BrandingManager
{
    private const DEFAULT_PRIMARY = '#113ea8';

    private const DEFAULT_SECONDARY = '#eef5ff';

    private const DEFAULT_FOOTER = 'Documento riservato, uso esclusivo del destinatario';

    private const ALLOWED_LOGO_EXTENSIONS = ['png', 'jpg', 'jpeg', 'svg', 'webp'];

    private const MAX_LOGO_SIZE_BYTES = 2 * 1024 * 1024; // 2MB, un logo non deve appesantire ogni email

    /**
     * @return array{display_name: string, primary_color: string, secondary_color: string, footer_text: string, disclaimer_text: string|null, contact_phone: string|null, contact_email: string|null, website: string|null, logo_data_uri: string, customer_logo_data_uri: string|null, wifire_logo_data_uri: string}
     */
    public function resolve(Customer $customer): array
    {
        return [
            'display_name' => $customer->brand_display_name ?: $customer->name,
            'primary_color' => $this->normalizeColor($customer->brand_primary_color) ?? self::DEFAULT_PRIMARY,
            'secondary_color' => $this->normalizeColor($customer->brand_secondary_color) ?? self::DEFAULT_SECONDARY,
            'footer_text' => $customer->brand_footer_text ?: self::DEFAULT_FOOTER,
            'disclaimer_text' => $customer->brand_disclaimer_text,
            'contact_phone' => $customer->brand_contact_phone,
            'contact_email' => $customer->brand_contact_email,
            'website' => $customer->brand_website,
            // Invariato per i consumer esistenti (print.blade.php): il logo
            // del cliente se caricato, altrimenti quello Wi-Fire di ripiego,
            // un solo valore, chi lo usa non distingue le due fonti.
            'logo_data_uri' => $this->logoDataUri($customer),
            // Dashboard V2 (revisione 15/09/2026, richiesta esplicitamente:
            // "logo cliente a sinistra SOLO se caricato, logo Wi-Fire
            // sempre a destra") - qui invece le due fonti vanno distinte:
            // null se il cliente non ha caricato nulla, mai un ripiego
            // silenzioso che confonderebbe "logo del cliente" con quello
            // di Wi-Fire duplicato due volte nello stesso header.
            'customer_logo_data_uri' => $this->customerLogoDataUri($customer),
            'wifire_logo_data_uri' => $this->wifireLogoDataUri(),
        ];
    }

    /**
     * Il logo del cliente se caricato, altrimenti quello di Wi-Fire di
     * serie - sempre come data URI, mai un percorso file: il chiamante
     * (print.blade.php) non ha bisogno di sapere se sta guardando il logo
     * del cliente o quello di ripiego.
     */
    private function logoDataUri(Customer $customer): string
    {
        return $this->customerLogoDataUri($customer) ?? $this->wifireLogoDataUri();
    }

    private function customerLogoDataUri(Customer $customer): ?string
    {
        if ($customer->brand_logo_path && Storage::disk('local')->exists($customer->brand_logo_path)) {
            $contents = Storage::disk('local')->get($customer->brand_logo_path);
            $mime = Storage::disk('local')->mimeType($customer->brand_logo_path) ?: 'image/png';

            return "data:{$mime};base64,".base64_encode($contents);
        }

        return null;
    }

    private function wifireLogoDataUri(): string
    {
        $defaultPath = public_path('images/wifire-logo.png');
        if (is_file($defaultPath)) {
            return 'data:image/png;base64,'.base64_encode(file_get_contents($defaultPath));
        }

        return '';
    }

    /**
     * @return array{path: string}
     */
    public function storeLogo(Customer $customer, UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::ALLOWED_LOGO_EXTENSIONS, true)) {
            throw new \InvalidArgumentException("Formato logo non consentito: .{$extension}");
        }
        if ($file->getSize() > self::MAX_LOGO_SIZE_BYTES) {
            throw new \InvalidArgumentException('Il logo è troppo grande (massimo 2MB).');
        }

        // Cancella il vecchio logo (se c'era) prima di salvare il nuovo -
        // altrimenti un cliente che cambia logo più volte accumula file
        // orfani mai referenziati da nessuna parte.
        if ($customer->brand_logo_path) {
            Storage::disk('local')->delete($customer->brand_logo_path);
        }

        // Nome fisico generato, mai quello originale (stesso principio già
        // in uso per il file manager cliente - CustomerDriveDisk): elimina
        // alla radice ogni rischio di path traversal dal nome file.
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = "customers/{$customer->id}/branding/{$filename}";
        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        return ['path' => $path];
    }

    public function deleteLogo(Customer $customer): void
    {
        if ($customer->brand_logo_path) {
            Storage::disk('local')->delete($customer->brand_logo_path);
        }
    }

    /**
     * Accetta sia "#113ea8" sia "113ea8" (un campo colore HTML5 manda
     * sempre il cancelletto, ma non ci si può affidare a un client
     * esterno) - null se non è un colore esadecimale valido, così un
     * valore corrotto non finisce mai nell'HTML del report.
     */
    private function normalizeColor(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_starts_with($value, '#') ? $value : "#{$value}";

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : null;
    }
}
