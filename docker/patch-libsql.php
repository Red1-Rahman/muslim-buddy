<?php

$base = getenv('PATCH_LIBSQL_BASE') ?: '/var/www';
$failed = false;

$connFile = $base.'/vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLConnection.php';
if (! file_exists($connFile)) {
    fwrite(STDERR, "Missing LibSQLConnection.php\n");
    $failed = true;
} else {
    $connContent = file_get_contents($connFile);

    if ($connContent === false) {
        fwrite(STDERR, "Unable to read LibSQLConnection.php\n");
        $failed = true;
    } elseif (strpos($connContent, 'protected function run(') === false) {
        $runMethod = <<<'PHP'


    protected function run($query, $bindings, \Closure $callback)
    {
        $bindings = $this->prepareBindings($bindings);

        $hasNamed = false;
        foreach ($bindings as $key => $val) {
            if (is_string($key)) { $hasNamed = true; break; }
        }

        if (!$hasNamed && !empty($bindings)) {
            $i = 0;
            $vals = array_values($bindings);
            $count = count($vals);

            $query = preg_replace_callback("/\?/", function () use (&$i, $count) {
                if ($i < $count) {
                    return ":p" . $i++;
                }
                return "?";
            }, $query);

            $named = [];
            foreach ($vals as $idx => $val) {
                $named[":p$idx"] = $val;
            }
            $bindings = $named;
        }

        return parent::run($query, $bindings, $callback);
    }
}
PHP;
        $patchedConnection = preg_replace('/\}\s*$/', $runMethod, $connContent);
        if ($patchedConnection === null || $patchedConnection === $connContent) {
            fwrite(STDERR, "LibSQLConnection ->run() patch pattern not found\n");
            $failed = true;
        } elseif (file_put_contents($connFile, $patchedConnection) === false) {
            fwrite(STDERR, "Unable to write LibSQLConnection.php\n");
            $failed = true;
        } else {
            echo "Patched LibSQLConnection ->run()\n";
        }
    } elseif (strpos($connContent, 'return parent::run($query, $bindings, $callback);') === false) {
        fwrite(STDERR, "LibSQLConnection ->run() patch pattern not found\n");
        $failed = true;
    }
}

$stmtFile = $base.'/vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLPDOStatement.php';
if (! file_exists($stmtFile)) {
    fwrite(STDERR, "Missing LibSQLPDOStatement.php\n");
    $failed = true;
} else {
    $content = file_get_contents($stmtFile);

    if ($content === false) {
        fwrite(STDERR, "Unable to read LibSQLPDOStatement.php\n");
        $failed = true;
    } else {
        $oldQuery = <<<'PHP'
    public function query(array $parameters = []): array
    {
        if (empty($parameters)) {
            $parameters = $this->bindings;
        }

        // Determine if parameters are named or positional
        if ($this->hasNamedParameters($parameters)) {
            $this->statement->bindNamed($parameters);
        } else {
            $this->statement->bindPositional(array_values($parameters));
        }

        return $this->statement->query()->fetchArray(LibSQL::LIBSQL_ALL);
    }
PHP;
        $newQuery = <<<'PHP'
    public function query(array $parameters = []): array
    {
        if (empty($parameters)) {
            $parameters = $this->bindings;
        }

        $namedParams = [];
        if ($this->hasNamedParameters($parameters)) {
            foreach ($parameters as $key => $val) {
                $namedParams[':'.ltrim((string) $key, ':')] = $val;
            }
        } else {
            foreach (array_values($parameters) as $idx => $val) {
                $namedParams[":p$idx"] = $val;
            }
        }

        $result = empty($namedParams)
            ? $this->statement->query()
            : $this->statement->query($namedParams);

        return $result->fetchArray(LibSQL::LIBSQL_ALL);
    }
PHP;
        $patchedQuery = str_replace($oldQuery, $newQuery, $content);
        $queryChanged = $patchedQuery !== $content;
        if (! $queryChanged && strpos($content, $newQuery) === false) {
            fwrite(STDERR, "LibSQLPDOStatement query patch pattern not found\n");
            $failed = true;
        }

        $oldExecute = <<<'PHP'
    public function execute(array $parameters = []): bool
    {
        if (empty($parameters)) {
            $parameters = $this->bindings;
        }

        try {
            // Determine if parameters are named or positional
            if ($this->hasNamedParameters($parameters)) {
                $this->statement->bindNamed($parameters);
            } else {
                $this->statement->bindPositional(array_values($parameters));
            }

            $this->affectedRows = $this->statement->execute($parameters);

            return true;
        } catch (\Exception $e) {
            // Handle exceptions as needed
            return false;
        }
    }
PHP;
        $newExecute = <<<'PHP'
    public function execute(array $parameters = []): bool
    {
        if (empty($parameters)) {
            $parameters = $this->bindings;
        }

        $namedParams = [];
        if ($this->hasNamedParameters($parameters)) {
            foreach ($parameters as $key => $val) {
                $namedParams[':'.ltrim((string) $key, ':')] = $val;
            }
        } else {
            foreach (array_values($parameters) as $idx => $val) {
                $namedParams[":p$idx"] = $val;
            }
        }

        $this->affectedRows = empty($namedParams)
            ? $this->statement->execute()
            : $this->statement->execute($namedParams);

        return true;
    }
PHP;
        $patchedExecute = str_replace($oldExecute, $newExecute, $patchedQuery);
        $executeChanged = $patchedExecute !== $patchedQuery;
        if (! $executeChanged && strpos($patchedQuery, $newExecute) === false) {
            fwrite(STDERR, "LibSQLPDOStatement execute patch pattern not found\n");
            $failed = true;
        }

        if ($patchedExecute !== $content) {
            if (file_put_contents($stmtFile, $patchedExecute) === false) {
                fwrite(STDERR, "Unable to write LibSQLPDOStatement.php\n");
                $failed = true;
            } else {
                echo "Patched LibSQLPDOStatement bindPositional\n";
            }
        }
    }
}

$connFile2 = $base.'/vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLConnection.php';
if (file_exists($connFile2)) {
    $content2 = file_get_contents($connFile2);

    if ($content2 === false) {
        fwrite(STDERR, "Unable to read LibSQLConnection.php\n");
        $failed = true;
    } else {
        $old2 = '            $statement = $this->getRawPdo()->prepare($query);

            $results = $statement->query($bindings);';

        $new2 = '            if (!empty($bindings) && !(count(array_filter(array_keys($bindings), "is_string")) > 0)) {
                $i = 0;
                $count = count($bindings);
                $query = preg_replace_callback("/\?/", function () use (&$i, $count) {
                    return $i < $count ? ":p" . $i++ : "?";
                }, $query);
                $named = [];
                foreach (array_values($bindings) as $idx => $val) {
                    $named[":p$idx"] = $val;
                }
                $bindings = $named;
            }
            $statement = $this->getRawPdo()->prepare($query);

            $results = $statement->query($bindings);';

        if (strpos($content2, $new2) !== false) {
            $patched2 = $content2;
        } elseif (strpos($content2, $old2) !== false) {
            $patched2 = str_replace($old2, $new2, $content2);
        } else {
            $patched2 = $content2;
            fwrite(STDERR, "LibSQLConnection select() patch pattern not found\n");
            $failed = true;
        }

        if ($patched2 !== $content2) {
            if (file_put_contents($connFile2, $patched2) === false) {
                fwrite(STDERR, "Unable to write LibSQLConnection.php\n");
                $failed = true;
            } else {
                echo "Patched LibSQLConnection select() direct query\n";
            }
        }
    }
} else {
    fwrite(STDERR, "Missing LibSQLConnection.php\n");
    $failed = true;
}

$databaseFile = $base.'/vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLDatabase.php';
if (! file_exists($databaseFile)) {
    fwrite(STDERR, "Missing LibSQLDatabase.php\n");
    $failed = true;
} else {
    $databaseContent = file_get_contents($databaseFile);

    if ($databaseContent === false) {
        fwrite(STDERR, "Unable to read LibSQLDatabase.php\n");
        $failed = true;
    } else {
        $oldPrepare = '            ($this->inTransaction() ? $this->tx : $this->db)->prepare($sql),';
        $newPrepare = <<<'PHP'
            ($this->inTransaction() ? $this->tx : $this->db)->prepare(
                preg_replace_callback('/\?/', function () use (&$i) {
                    return ':p'.$i++;
                }, $sql),
            ),
PHP;
        $patchedDatabase = str_replace($oldPrepare, $newPrepare, $databaseContent);

        if ($patchedDatabase !== $databaseContent) {
            $prepareMarker = '        return new LibSQLPDOStatement(';
            if (substr_count($patchedDatabase, $prepareMarker) !== 1) {
                fwrite(STDERR, "LibSQLDatabase prepare() patch pattern not found\n");
                $failed = true;
            } else {
                $patchedDatabase = str_replace(
                    $prepareMarker,
                    "        \$i = 0;\n\n        return new LibSQLPDOStatement(",
                    $patchedDatabase
                );
                if ($patchedDatabase === $databaseContent || file_put_contents($databaseFile, $patchedDatabase) === false) {
                    fwrite(STDERR, "Unable to apply LibSQLDatabase prepare() patch\n");
                    $failed = true;
                } else {
                    echo "Patched LibSQLDatabase prepare() positional placeholders\n";
                }
            }
        } elseif (strpos($databaseContent, "return ':p'.\$i++") === false) {
            fwrite(STDERR, "LibSQLDatabase prepare() patch pattern not found\n");
            $failed = true;
        }
    }
}

if ($failed) {
    exit(1);
}
