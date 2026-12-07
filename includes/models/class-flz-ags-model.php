<?php

defined('ABSPATH') || exit;

use flz_db_objects\FlzDbObject;
use flz_db_objects\FlzDbTransaction;

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Gemeinsame Datenbankbasis der AG-Modelle.
 *
 * Einfache CRUD-Operationen und kontrollierte Custom-Queries erbt das Modell
 * von FlzDbObject. Diese Klasse bündelt nur noch den fachlichen Zugriff auf
 * Transaktionen, damit AG-Servicecode keine Infrastrukturdetails kennen muss.
 */
abstract class FLZ_AGS_Model extends FlzDbObject
{
    /**
     * Führt einen mehrteiligen Schreibvorgang innerhalb einer Transaktion aus.
     *
     * Die Callback-Exception bleibt als vorherige Exception erhalten. Schlägt
     * zusätzlich das Rollback fehl, enthält die neue Meldung beide Ursachen.
     *
     * @throws FlzDbObjectsException Bei Start-, Callback-, Commit- oder Rollbackfehlern.
     */
    public static function transaction(callable $callback, string $operation)
    {
        return FlzDbTransaction::run($callback, $operation);
    }
}
