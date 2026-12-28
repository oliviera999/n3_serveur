<?php

declare(strict_types=1);

namespace App\Mcp\Sql;

use App\Mcp\Support\SecretScanner;

/**
 * Message d'une erreur SQL, montrable à l'administrateur qui a écrit la requête : il doit pouvoir la
 * corriger (colonne inconnue, faute de syntaxe) sans que le message laisse sortir une donnée.
 *
 * La base recopie dans ses messages le texte de la requête et parfois des valeurs lues ou des noms de
 * compte (« Incorrect … value: 'x' », « XPATH syntax error: 'x' », « denied to user 'u'@'h' »). Seuls
 * les codes connus pour ne citer que des noms de la requête gardent donc leur partie entre guillemets.
 */
final class SqlErrorMessage
{
    private const MAX_LENGTH = 300;

    private const SYNTAX = 1064;

    /** Erreurs MySQL / MariaDB qui ne citent que des identifiants ou une position de la requête. */
    private const IDENTIFIERS_ONLY = [
        1046, 1049, 1051, 1052, 1054, 1055, 1056, 1060, 1066, 1109, 1111, 1140, 1146, 1176, 1222, 1241, 1242, 1247, 1248, 1305,
    ];

    /** Explication en français, par code. */
    private const HINTS = [
        1052 => 'Colonne ambiguë : préciser la table (table.colonne).',
        1054 => 'Colonne inconnue : voir iot_db_schema.',
        self::SYNTAX => 'Faute de syntaxe près du texte cité.',
        1142 => 'Lecture non autorisée pour le compte de la base.',
        1143 => 'Lecture non autorisée pour le compte de la base.',
        1317 => 'Requête interrompue.',
        1792 => 'Écriture refusée : la lecture se fait en transaction READ ONLY.',
        1969 => 'Délai dépassé : réduire la période ou ajouter LIMIT.',
        3024 => 'Délai dépassé : réduire la période ou ajouter LIMIT.',
    ];

    /** @param string $database nom de la base, retiré du message : il contient souvent le compte d'hébergement */
    public static function describe(\PDOException $e, string $driver, string $database = ''): string
    {
        $code = is_array($e->errorInfo) ? (int) ($e->errorInfo[1] ?? 0) : 0;
        $detail = is_array($e->errorInfo) && is_string($e->errorInfo[2] ?? null) ? $e->errorInfo[2] : $e->getMessage();
        // Une ligne ; le préfixe « SQLSTATE[…]: … » n'apprend rien de plus que le code.
        $detail = trim((string) preg_replace('/\s+/', ' ', mb_scrub($detail)));

        if ($database !== '') {
            $detail = str_replace(['`' . $database . '`.', $database . '.'], '', $detail);
        }

        if ($driver === 'mysql') {
            $detail = match (true) {
                $code === self::SYNTAX => self::hideLiterals($detail),
                in_array($code, self::IDENTIFIERS_ONLY, true) => $detail,
                default => self::hideQuoted($detail),
            };
            $hint = self::HINTS[$code] ?? null;
        } else {
            $detail = self::hideLiterals($detail);
            $hint = null;
        }

        $detail = SecretScanner::mask($detail);
        // Adresse coupée par la base (sans domaine complet), puis chemins du serveur.
        $detail = (string) preg_replace('/[\w.+-]+@[\w.-]*/u', '[e-mail masqué]', $detail);
        $detail = (string) preg_replace('#(?<![\w.])(?:\.{0,2}(?:/[\w.\#@-]+){2,}/?|[A-Za-z]:\\\\[^\s\'"]+)#u', '[chemin masqué]', $detail);
        if (mb_strlen($detail) > self::MAX_LENGTH) {
            $detail = mb_substr($detail, 0, self::MAX_LENGTH) . '…';
        }

        return 'Erreur SQL' . ($code > 0 ? ' ' . $code : '') . ' : ' . $detail . ($hint !== null ? ' — ' . $hint : '');
    }

    /**
     * Du premier au dernier guillemet : une valeur peut elle-même contenir des guillemets. La suite n'est
     * gardée que si elle a la forme d'une fin de message ; sinon il a été coupé au milieu d'une valeur.
     */
    private static function hideQuoted(string $text): string
    {
        if (preg_match('/^([^\'"]*)[\'"].*[\'"]([^\'"]*)$/us', $text, $m) !== 1) {
            return (string) preg_replace('/[\'"].*$/us', '[valeur masquée]', $text);
        }
        $isTail = preg_match('/^(?:$| at row \d| for (?:column|key|table) | not found| \()/u', $m[2]) === 1
            && substr_count($text, "'") % 2 === 0;

        return $m[1] . '[valeur masquée]' . ($isTail ? $m[2] : '');
    }

    /**
     * Texte de la requête cité par la base (« … near 'xxx' at line 1 ») : la position reste lisible, les
     * valeurs littérales, même coupées, sont remplacées par '…'.
     */
    private static function hideLiterals(string $text): string
    {
        if (preg_match('/^(.*?\bnear )([\'"])(.*)\2(.*?)$/us', $text, $m) !== 1) {
            return $text;
        }

        return $m[1] . '« ' . preg_replace('/\'(?:[^\'\\\\]|\\\\.|\'\')*(?:\'|$)|"(?:[^"\\\\]|\\\\.|"")*(?:"|$)/us', "'…'", $m[3]) . ' »' . $m[4];
    }
}
