<?php

namespace App\Services;

use App\Models\DataBackup;
use App\Models\User;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Builds the owner's one-click backup: a .zip holding database.sql (every
 * table that matters, as SQL that phpMyAdmin can import) and the uploaded
 * files (cottage photos, payment screenshots), which live outside the
 * database. Made for hosting without a command line (InfinityFree).
 */
class DataBackupService
{
    /** Short-lived or rebuildable tables, left out of the backup. */
    private const SKIP_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    /** Uploaded files, relative to storage/app. */
    private const FILE_ROOTS = ['private', 'public'];

    private const ROWS_PER_INSERT = 100;

    /**
     * @return string path of the finished .zip in the temp folder; the caller deletes it after sending
     */
    public function create(User $owner): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('This server is missing the PHP zip extension.');
        }

        $sqlPath = tempnam(sys_get_temp_dir(), 'bookease-sql-');
        $zipPath = tempnam(sys_get_temp_dir(), 'bookease-backup-');

        try {
            $this->writeSql($sqlPath);

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file.');
            }
            $zip->addFile($sqlPath, 'database.sql');
            $zip->addFromString('README.txt', $this->readme());
            $files = $this->addUploads($zip);
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($zipPath);

            throw $e;
        } finally {
            @unlink($sqlPath);
        }

        DataBackup::create(['user_id' => $owner->id, 'size_bytes' => (int) filesize($zipPath), 'files_count' => $files]);

        return $zipPath;
    }

    public function downloadName(): string
    {
        return 'bookease-backup-'.now()->format('Y-m-d-His').'.zip';
    }

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $name) => str_starts_with($name, 'sqlite_') || in_array($name, self::SKIP_TABLES, true))
            ->sort()
            ->values()
            ->all();
    }

    private function writeSql(string $path): void
    {
        $out = fopen($path, 'w');
        $pdo = DB::connection()->getPdo();

        fwrite($out, '-- BookEase backup, made '.now()->toDateTimeString().' ('.config('app.url').")\n");
        fwrite($out, "-- Import in phpMyAdmin: open the BookEase database, then Import this file.\n\n");
        fwrite($out, "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n");

        foreach ($this->tables() as $table) {
            fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n".$this->createStatement($table).";\n\n");

            $batch = [];
            foreach (DB::table($table)->cursor() as $row) {
                $batch[] = '('.implode(',', array_map(
                    fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value),
                    (array) $row,
                )).')';

                if (count($batch) === self::ROWS_PER_INSERT) {
                    $this->writeInsert($out, $table, $batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $this->writeInsert($out, $table, $batch);
            }
            fwrite($out, "\n");
        }

        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($out);
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $rows
     */
    private function writeInsert($out, string $table, array $rows): void
    {
        fwrite($out, "INSERT INTO `{$table}` VALUES\n".implode(",\n", $rows).";\n");
    }

    private function createStatement(string $table): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return (string) DB::selectOne('select sql from sqlite_master where type = ? and name = ?', ['table', $table])->sql;
        }

        return (string) array_values((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))[1];
    }

    private function addUploads(ZipArchive $zip): int
    {
        $count = 0;

        foreach (self::FILE_ROOTS as $root) {
            $base = storage_path('app/'.$root);
            if (! is_dir($base)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->getFilename() === '.gitignore') {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
                $zip->addFile($file->getPathname(), "files/{$root}/{$relative}");
                $count++;
            }
        }

        return $count;
    }

    private function readme(): string
    {
        return implode("\n", [
            'BookEase backup (Labnasan Resort)',
            '',
            "This file holds guests' personal data (names, emails, bookings, payment",
            'screenshots). Keep it somewhere private, such as your own computer or a',
            "private Google Drive folder. Don't email it or share it around (Data",
            'Privacy Act).',
            '',
            'To restore:',
            '1. database.sql: in phpMyAdmin, open the BookEase database, then Import',
            '   this file. It replaces the tables that are there now.',
            '2. files/: upload files/private and files/public into storage/app/ on',
            '   the server, through the File Manager.',
            '',
        ]);
    }
}
