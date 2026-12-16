<?php

defined('ABSPATH') || exit;

use flzlib_db_objects\FlzlibDbObject;
use flzlib_db_objects\FlzlibDbTransaction;

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Gemeinsame Datenbankbasis der AG-Modelle.
 *
 * Einfache CRUD-Operationen und kontrollierte Custom-Queries erbt das Modell
 * von FlzlibDbObject. Diese Klasse bündelt nur noch den fachlichen Zugriff auf
 * Transaktionen, damit AG-Servicecode keine Infrastrukturdetails kennen muss.
 */
abstract class FLZ_AGS_Model extends FlzlibDbObject
{
    /**
     * Führt einen mehrteiligen Schreibvorgang innerhalb einer Transaktion aus.
     *
     * Die Callback-Exception bleibt als vorherige Exception erhalten. Schlägt
     * zusätzlich das Rollback fehl, enthält die neue Meldung beide Ursachen.
     *
     * @throws FlzlibDbObjectsException Bei Start-, Callback-, Commit- oder Rollbackfehlern.
     */
    public static function transaction(callable $callback, string $operation)
    {
        return FlzlibDbTransaction::run($callback, $operation);
    }
}
