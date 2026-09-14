<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SystemLogController extends Controller
{
    /**
     * Quante righe leggere dalla coda del file: solo root può vederlo e il
     * file può arrivare a decine di MB (vedi troubleshooting 11/09/2026),
     * quindi non va mai caricato per intero - solo l'ultima porzione.
     */
    private const int TAIL_BYTES = 2 * 1024 * 1024;

    private const int MAX_ENTRIES = 300;

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'level' => ['nullable', 'string', 'in:emergency,alert,critical,error,warning,notice,info,debug'],
            'q' => ['nullable', 'string', 'max:200'],
        ]);
        $level = $validated['level'] ?? null;
        $search = trim((string) ($validated['q'] ?? ''));

        $path = storage_path('logs/laravel.log');
        $entries = collect();
        $fileSizeBytes = 0;

        if (is_file($path)) {
            $fileSizeBytes = filesize($path) ?: 0;
            $entries = $this->parseEntries($this->readTail($path))
                ->when($level !== null, fn ($entries) => $entries->where('level', $level))
                ->when($search !== '', fn ($entries) => $entries->filter(
                    fn (array $entry): bool => str_contains(strtolower($entry['message']), strtolower($search))
                ))
                ->take(-self::MAX_ENTRIES)
                ->reverse()
                ->values();
        }

        return view('admin.system-logs.index', [
            'entries' => $entries,
            'level' => $level,
            'search' => $search,
            'fileSizeBytes' => $fileSizeBytes,
            'truncated' => $fileSizeBytes > self::TAIL_BYTES,
        ]);
    }

    private function readTail(string $path): string
    {
        $size = filesize($path) ?: 0;
        if ($size <= self::TAIL_BYTES) {
            return (string) file_get_contents($path);
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        fseek($handle, -self::TAIL_BYTES, SEEK_END);
        $chunk = (string) fread($handle, self::TAIL_BYTES);
        fclose($handle);

        // La prima riga letta è quasi certamente spezzata a metà (abbiamo
        // iniziato a leggere da un punto arbitrario del file) - la scarto.
        $firstNewline = strpos($chunk, "\n");

        return $firstNewline === false ? $chunk : substr($chunk, $firstNewline + 1);
    }

    /**
     * Un log entry Laravel inizia con "[data] canale.LIVELLO: messaggio" e
     * può proseguire su più righe (stack trace) finché non arriva la
     * prossima riga che rispetta di nuovo quel formato.
     *
     * @return Collection<int, array{timestamp: string, level: string, message: string}>
     */
    private function parseEntries(string $content): Collection
    {
        $pattern = '/^\[(?P<timestamp>\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2})[^\]]*\]\s+\S+\.(?P<level>[A-Z]+):\s*(?P<message>.*)$/';

        $entries = collect();
        $current = null;

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if (preg_match($pattern, $line, $matches) === 1) {
                if ($current !== null) {
                    $entries->push($current);
                }
                $current = [
                    // config('app.timezone') è UTC (config/app.php): senza
                    // conversione, la pagina mostrava orari con 1-2 ore di
                    // scarto rispetto all'ora italiana - richiesto
                    // esplicitamente il 14/09/2026.
                    'timestamp' => Carbon::createFromFormat('Y-m-d\TH:i:s', str_replace(' ', 'T', $matches['timestamp']), 'UTC')
                        ->timezone('Europe/Rome')
                        ->format('d/m/Y H:i:s'),
                    'level' => strtolower($matches['level']),
                    'message' => $matches['message'],
                ];

                continue;
            }

            if ($current !== null && $line !== '') {
                $current['message'] .= "\n".$line;
            }
        }

        if ($current !== null) {
            $entries->push($current);
        }

        return $entries;
    }
}
