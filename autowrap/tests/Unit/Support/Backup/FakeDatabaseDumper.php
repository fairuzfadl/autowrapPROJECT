<?php

namespace Tests\Unit\Support\Backup;

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;

/**
 * DatabaseDumper palsu untuk tes BackupService/BackupJob/perintah backup:*: menulis dump SQL yang bentuknya
 * seperti keluaran mysqldump (termasuk baris penutup), dan merekam pemanggilan restore().
 */
final class FakeDatabaseDumper implements DatabaseDumper
{
    public int $dumps = 0;

    /** @var list<array{file: string, database: string, create: bool, sql: string}> */
    public array $restores = [];

    public ?BackupFailed $failDump = null;

    public ?BackupFailed $failRestore = null;

    public string $sql;

    public function __construct(public string $name = 'autowrap_fake', ?string $sql = null)
    {
        $this->sql = $sql ?? self::sampleSql();
    }

    /**
     * Dump contoh mirip mysqldump: $tables tabel, masing-masing satu baris INSERT, lalu baris penutup.
     * $padding menambah ukuran (teks yang dapat dimampatkan) untuk menguji berkas lebih besar.
     */
    public static function sampleSql(int $tables = 3, int $padding = 0, bool $footer = true): string
    {
        $sql = "-- MySQL dump 10.13  Distrib 8.0.30, for Win64 (x86_64)\n--\n-- Host: 127.0.0.1    Database: autowrap_fake\n"
            ."-- ------------------------------------------------------\n\n/*!40101 SET NAMES utf8mb4 */;\n\n";

        for ($i = 1; $i <= $tables; $i++) {
            $sql .= "DROP TABLE IF EXISTS `tabel_{$i}`;\n"
                ."CREATE TABLE `tabel_{$i}` (\n  `id` bigint unsigned NOT NULL AUTO_INCREMENT,\n  `nama` varchar(100) DEFAULT NULL,\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB;\n\n"
                ."INSERT INTO `tabel_{$i}` VALUES (1,'Pemilik Bengkel \u{00e9}\u{1F600}');\n\n";
        }

        if ($padding > 0) {
            $sql .= '-- '.str_repeat('data-tambahan ', intdiv($padding, 14) + 1)."\n";
        }

        if ($footer) {
            $sql .= "\n-- Dump completed on 2026-12-08  2:00:01\n";
        }

        return $sql;
    }

    public function database(): string
    {
        return $this->name;
    }

    public function dump(string $file): void
    {
        $this->dumps++;

        if ($this->failDump !== null) {
            throw $this->failDump;
        }

        file_put_contents($file, $this->sql);
    }

    public function restore(string $file, string $database, bool $create = false): void
    {
        $this->restores[] = ['file' => $file, 'database' => $database, 'create' => $create, 'sql' => (string) file_get_contents($file)];

        if ($this->failRestore !== null) {
            throw $this->failRestore;
        }
    }
}
