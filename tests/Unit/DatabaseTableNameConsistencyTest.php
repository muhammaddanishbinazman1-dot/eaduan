<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class DatabaseTableNameConsistencyTest extends TestCase
{
    public function test_database_table_references_match_the_schema_case(): void
    {
        $root = dirname(__DIR__, 2);
        $schema = file_get_contents($root.'/database/schema/mysql-schema.sql');
        preg_match_all('/^CREATE TABLE \x60(\w+)\x60/m', $schema, $schemaTables);

        $files = $this->databaseSourceFiles($root);
        $tables = $schemaTables[1];

        foreach ($files as $contents) {
            preg_match_all(
                "/Schema::create\(\s*['\"](\w+)['\"]|\bCREATE TABLE(?: IF NOT EXISTS)?\s+\x60?(\w+)/i",
                $contents,
                $createdTables,
                PREG_SET_ORDER
            );

            foreach ($createdTables as $match) {
                $tables[] = $match[2] ?? $match[1];
            }
        }

        $tables = array_values(array_unique($tables));
        $this->assertNotEmpty($tables);
        $this->assertSame(array_map(strtolower(...), $tables), $tables);

        // SQLite menerima perbezaan huruf, jadi semak rujukan secara tepat terhadap skema.
        $knownTables = array_fill_keys($tables, true);
        $mismatches = [];

        foreach ($files as $file => $contents) {
            preg_match_all(
                <<<'REGEX'
                ~(?:
                    \b(?:table|join|leftJoin|rightJoin|from|hasTable|hasColumn|on|exists|unique)\(\s*['"]
                    | \b(?:exists|unique):
                    | \b(?:FROM|JOIN|UPDATE|INTO|ALTER\s+TABLE|LIKE|REFERENCES|ON)\s+[\x60]?
                    | ['"\x60](?=\w+\.)
                )(\w+)\b~ix
                REGEX,
                $contents,
                $references
            );

            foreach (array_unique($references[1]) as $reference) {
                if ($reference !== strtolower($reference) && isset($knownTables[strtolower($reference)])) {
                    $mismatches[] = "$file: $reference";
                }
            }
        }

        $this->assertSame([], $mismatches);
    }

    /**
     * @return array<string, string>
     */
    private function databaseSourceFiles(string $root): array
    {
        $files = [];

        foreach (['app', 'database/migrations', 'database/seeders'] as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root.'/'.$directory, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $path = $file->getPathname();
                    $files[substr($path, strlen($root) + 1)] = file_get_contents($path);
                }
            }
        }

        return $files;
    }
}
