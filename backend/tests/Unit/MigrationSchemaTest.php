<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * MariaDB/MySQL (explicit_defaults_for_timestamp=OFF, as in XAMPP) silently adds
 * "ON UPDATE CURRENT_TIMESTAMP" to the first NOT NULL TIMESTAMP column of a
 * table, so any update (e.g. counting a wrong OTP attempt) would overwrite it.
 * SQLite tests cannot see that, so the migrations are checked statically:
 * required date-times must use dateTime(), not timestamp().
 */
class MigrationSchemaTest extends TestCase
{
    public function test_no_not_null_timestamp_columns(): void
    {
        $offenders = [];
        foreach (glob(__DIR__.'/../../database/migrations/*.php') as $file) {
            foreach (file($file) as $n => $line) {
                if (preg_match("/->timestamp\('[a-z_]+'\)/", $line) && ! str_contains($line, '->nullable()') && ! str_contains($line, '->useCurrent()')) {
                    $offenders[] = basename($file).':'.($n + 1).' '.trim($line);
                }
            }
        }
        $this->assertSame([], $offenders);
    }
}
