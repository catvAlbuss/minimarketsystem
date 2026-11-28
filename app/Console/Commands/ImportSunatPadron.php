<?php

namespace App\Console\Commands;

use App\Documents\PadronImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Descarga el padrón reducido del RUC de SUNAT y lo carga en la base (docs/11 §3). Solo descarga si SUNAT
 * publicó una versión nueva (Last-Modified), salvo con --force. Con --file usa un archivo local.
 */
#[Signature('sunat:padron-import {--file= : ZIP o TXT ya descargado} {--force : Descargar aunque no haya versión nueva}')]
#[Description('Carga el padrón reducido del RUC de SUNAT para consultar RUC sin costo')]
class ImportSunatPadron extends Command
{
    public function handle(PadronImporter $importer): int
    {
        $file = $this->option('file');
        $modifiedAt = null;
        $downloaded = false;

        if ($file === null) {
            $url = (string) config('services.sunat.padron_url');
            $modifiedAt = $this->remoteModifiedAt($url);

            if (! $this->option('force') && $modifiedAt !== null && $this->alreadyImported($modifiedAt)) {
                $this->info('El padrón ya está al día ('.$modifiedAt->toDateTimeString().').');

                return self::SUCCESS;
            }

            $file = storage_path('app/private/sunat/padron_reducido_ruc.zip');
            File::ensureDirectoryExists(dirname($file));
            $this->info('Descargando el padrón de SUNAT (~400 MB)…');

            try {
                Http::timeout(1800)->connectTimeout(15)->sink($file)->get($url)->throw();
            } catch (Throwable $e) {
                File::delete($file);
                $this->error('No se pudo descargar el padrón: '.$e->getMessage());

                return self::FAILURE;
            }
            $downloaded = true;
        }

        $this->info('Cargando el padrón…');
        $started = microtime(true);

        try {
            $result = $importer->import($file, $modifiedAt, function (int $read): void {
                if ($read % 1_000_000 === 0) {
                    $this->line(number_format($read).' filas…');
                }
            });
        } catch (Throwable $e) {
            $this->error('La carga falló: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($downloaded) {
                File::delete($file);
            }
        }

        $this->info(sprintf('Listo: %s filas leídas, %s nuevas o cambiadas, en %d s.',
            number_format($result['rows_read']), number_format($result['rows_changed']), (int) (microtime(true) - $started)));

        return self::SUCCESS;
    }

    private function remoteModifiedAt(string $url): ?Carbon
    {
        try {
            $header = Http::timeout(20)->head($url)->header('Last-Modified');
        } catch (Throwable) {
            return null;
        }

        return $header !== '' ? Carbon::parse($header) : null;
    }

    private function alreadyImported(Carbon $modifiedAt): bool
    {
        return DB::table('sunat_padron_imports')
            ->where('status', 'done')
            ->where('source_modified_at', '>=', $modifiedAt)
            ->exists();
    }
}
