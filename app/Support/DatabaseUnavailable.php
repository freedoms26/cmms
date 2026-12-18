<?php

namespace App\Support;

use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Tells "the database server refused or dropped the connection" apart from
 * an ordinary SQL bug, so the first can get a plain-language 503 page while
 * the second still surfaces normally.
 *
 * Laravel's own LostConnectionDetector matches on exact message strings and
 * misses variants such as "SQLSTATE[HY000] [2002] Operation not permitted"
 * (seen on the shared host when MySQL briefly refuses sockets), so the MySQL
 * client error code is checked as well.
 */
class DatabaseUnavailable
{
    // 1040 too many connections, 1203 max_user_connections, 2002/2003/2005
    // cannot reach server, 2006 server gone away, 2013 lost connection.
    private const PATTERN = '/SQLSTATE\[(?:HY000|08\w{3})\]\s*\[(1040|1203|2002|2003|2005|2006|2013)\]/';

    public static function matches(Throwable $e): bool
    {
        foreach (self::chain($e) as $error) {
            if (preg_match(self::PATTERN, $error->getMessage())) {
                return true;
            }

            if ((new LostConnectionDetector)->causedByLostConnection($error)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The MySQL client error code (e.g. "2002"), shown to the user as a
     * reference they can pass to the admin. Null when the message has none.
     */
    public static function code(Throwable $e): ?string
    {
        foreach (self::chain($e) as $error) {
            if (preg_match(self::PATTERN, $error->getMessage(), $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * @return list<PDOException|QueryException>
     */
    private static function chain(Throwable $e): array
    {
        $errors = [];

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof QueryException || $current instanceof PDOException) {
                $errors[] = $current;
            }
        }

        return $errors;
    }
}
