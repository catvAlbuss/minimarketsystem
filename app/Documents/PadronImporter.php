<?php

namespace App\Documents;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Carga el padrón reducido del RUC de SUNAT (padron_reducido_ruc.zip, ~400 MB comprimido, ~11 millones de
 * filas en ISO-8859-1 separadas por "|") en `sunat_taxpayers`.
 *
 * Lee el ZIP como flujo, sin descomprimirlo a disco, y procesa bloques: COPY a una tabla temporal y luego
 * un upsert que solo escribe las filas que cambiaron (cada noche son pocas). No usa DDL sobre tablas
 * reales, así que corre con el usuario de la aplicación desde el scheduler. Las consultas nunca ven el
 * padrón a medias de forma inconsistente: cada fila se actualiza en su sitio.
 */
final class PadronImporter
{
    public const CHUNK = 20_000;

    /** Columnas del archivo: RUC|NOMBRE|ESTADO|CONDICIÓN|UBIGEO|TIPO VÍA|NOMBRE VÍA|CÓD. ZONA|TIPO ZONA|NÚMERO|INTERIOR|LOTE|DPTO|MANZANA|KM| */
    private const COLUMNS = 15;

    /**
     * @param  string  $path  ZIP oficial o el .txt ya extraído
     * @param  (callable(int): void)|null  $progress  recibe las filas leídas hasta el momento
     * @return array{rows_read: int, rows_changed: int}
     */
    public function import(string $path, ?CarbonInterface $sourceModifiedAt = null, ?callable $progress = null): array
    {
        $importId = DB::table('sunat_padron_imports')->insertGetId([
            'status' => 'running', 'source_modified_at' => $sourceModifiedAt, 'started_at' => now(),
        ]);

        $read = 0;
        $changed = 0;

        try {
            $stream = $this->open($path);
            DB::statement('CREATE TEMP TABLE IF NOT EXISTS padron_chunk (ruc text, name text, status text, domicile_condition text, ubigeo text, address text)');

            fgets($stream); // cabecera
            $rows = [];
            while (($line = fgets($stream)) !== false) {
                $row = $this->parse($line);
                if ($row === null) {
                    continue;
                }
                $rows[] = $row;
                if (count($rows) === self::CHUNK) {
                    $changed += $this->flush($rows);
                    $read += count($rows);
                    $rows = [];
                    $progress && $progress($read);
                }
            }
            if ($rows !== []) {
                $changed += $this->flush($rows);
                $read += count($rows);
                $progress && $progress($read);
            }
            fclose($stream);

            if ($read === 0) {
                throw new RuntimeException('El padrón llegó vacío o con otro formato.');
            }

            DB::table('sunat_padron_imports')->where('id', $importId)->update([
                'status' => 'done', 'rows_read' => $read, 'rows_changed' => $changed, 'finished_at' => now(),
            ]);
            Cache::forget('documents:padron-loaded');
        } catch (Throwable $e) {
            DB::table('sunat_padron_imports')->where('id', $importId)->update([
                'status' => 'failed', 'rows_read' => $read, 'rows_changed' => $changed,
                'error' => mb_substr($e->getMessage(), 0, 500), 'finished_at' => now(),
            ]);

            throw $e;
        } finally {
            DB::statement('DROP TABLE IF EXISTS padron_chunk');
        }

        return ['rows_read' => $read, 'rows_changed' => $changed];
    }

    /**
     * Una línea del archivo → fila lista para COPY (tabulada y escapada), o null si no es válida. Los
     * campos en blanco o "-" viajan vacíos y el upsert los guarda como NULL (NULLIF): así no depende de
     * cómo cada versión de PDO escapa el marcador de nulo de COPY.
     */
    public function parse(string $line): ?string
    {
        $line = mb_convert_encoding(rtrim($line, "\r\n"), 'UTF-8', 'Windows-1252');
        $fields = explode('|', $line);
        if (count($fields) < self::COLUMNS || preg_match('/^\d{11}$/', $fields[0]) !== 1) {
            return null;
        }

        $value = fn (int $i): ?string => ($v = trim($fields[$i])) === '' || $v === '-' ? null : $v;
        $name = $value(1);
        if ($name === null) {
            return null;
        }

        $ubigeo = $value(4);

        return implode("\t", array_map($this->escape(...), [
            $fields[0],
            mb_substr($name, 0, 200),
            mb_substr($value(2) ?? 'SIN ESTADO', 0, 40),
            mb_substr($value(3) ?? 'SIN CONDICIÓN', 0, 40),
            $ubigeo !== null && preg_match('/^\d{6}$/', $ubigeo) === 1 ? $ubigeo : null,
            $this->address($value),
        ]));
    }

    /**
     * Domicilio fiscal legible, como lo muestra la consulta RUC: "AV. JAVIER PRADO NRO. 123 INT. 4 URB. X".
     *
     * @param  callable(int): ?string  $value
     */
    private function address(callable $value): ?string
    {
        $parts = array_filter([
            trim(($value(5) ?? '').' '.($value(6) ?? '')),
            $value(9) !== null ? 'NRO. '.$value(9) : null,
            $value(10) !== null ? 'INT. '.$value(10) : null,
            $value(11) !== null ? 'LT. '.$value(11) : null,
            $value(12) !== null ? 'DPTO. '.$value(12) : null,
            $value(13) !== null ? 'MZA. '.$value(13) : null,
            $value(14) !== null ? 'KM. '.$value(14) : null,
            trim(($value(7) ?? '').' '.($value(8) ?? '')),
        ], fn (?string $part) => $part !== null && $part !== '');

        return $parts === [] ? null : mb_substr(implode(' ', $parts), 0, 300);
    }

    private function escape(?string $value): string
    {
        return $value === null ? '' : strtr($value, ['\\' => '\\\\', "\t" => '\t', "\n" => '\n', "\r" => '\r']);
    }

    /** @param  list<string>  $rows */
    private function flush(array $rows): int
    {
        $pdo = DB::connection()->getPdo();

        return DB::transaction(function () use ($pdo, $rows): int {
            DB::statement('TRUNCATE padron_chunk');
            method_exists($pdo, 'copyFromArray')
                ? $pdo->copyFromArray('padron_chunk', $rows, "\t", '')
                : $pdo->pgsqlCopyFromArray('padron_chunk', $rows, "\t", '');

            return DB::affectingStatement(<<<'SQL'
                INSERT INTO sunat_taxpayers (ruc, name, status, domicile_condition, ubigeo, address)
                SELECT DISTINCT ON (ruc) ruc, name, status, domicile_condition, NULLIF(ubigeo, ''), NULLIF(address, '') FROM padron_chunk
                ON CONFLICT (ruc) DO UPDATE SET
                    name = EXCLUDED.name, status = EXCLUDED.status, domicile_condition = EXCLUDED.domicile_condition,
                    ubigeo = EXCLUDED.ubigeo, address = EXCLUDED.address
                WHERE (sunat_taxpayers.name, sunat_taxpayers.status, sunat_taxpayers.domicile_condition, sunat_taxpayers.ubigeo, sunat_taxpayers.address)
                    IS DISTINCT FROM (EXCLUDED.name, EXCLUDED.status, EXCLUDED.domicile_condition, EXCLUDED.ubigeo, EXCLUDED.address)
                SQL);
        });
    }

    /** @return resource */
    private function open(string $path)
    {
        if (! str_ends_with(strtolower($path), '.zip')) {
            return fopen($path, 'r') ?: throw new RuntimeException("No se pudo abrir {$path}.");
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true || $zip->numFiles < 1) {
            throw new RuntimeException('El ZIP del padrón está dañado o incompleto.');
        }

        $entry = (string) $zip->getNameIndex(0);
        $zip->close();
        $stream = fopen("zip://{$path}#{$entry}", 'r');
        if ($stream === false) {
            throw new RuntimeException("No se pudo leer {$entry} del ZIP.");
        }

        return $stream;
    }
}
