<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Contributors hold Copyright (c) to their code submissions.

    This file is part of Ploopi.

    Ploopi is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    Ploopi is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Ploopi; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

/**
 * Classe abstraite globale du module
 *
 * @package dbreport
 * @copyright Ovensia
 * @author Stéphane Escaich
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

abstract class dbreport {

    /**
     * ACTION : Gérer les requêtes
     */
    const _ACTION_MANAGE = 10;
    /**
     * ACTION : Verrouiller les requêtes
     */
    const _ACTION_LOCK = 99;

    // Liste des opérations
    private static $_arrOperations = array(
        'groupby' => 'Regroupement',
        'intervals' => 'Regroupement par Intervalles',
        'sum' => 'Somme',
        'avg' => 'Moyenne',
        'min' => 'Min',
        'max' => 'Max',
        'count' => "Nombre d'occurences",
        'count_distinct' => "Nombre d'occurences distinctes",
        'stddev_pop' => 'Ecart type de la population',
        'stddev_samp' => "Ecart type de l'échantillon",
        'var_pop' => 'Variance de la population',
        'var_samp' => "Variance de l'échantillon"
    );

    // Liste des ordres de tri
    private static $_arrSorts = array(
        'asc' => 'Croissant',
        'desc' => 'Décroissant'
    );

    // Liste des critères pour les filtres
    private static $_arrCriterias = array(
        '=' => '=',
        '<' => '<',
        '>' => '>',
        '<=' => '<=',
        '>=' => '>=',
        '<>' => '<>',
        'like' => 'Contient',
        'begining' => 'Commence par',
        'ending' => 'Termine par',
        'between' => 'Entre',
        'in' => 'Dans la liste de valeurs'
    );

    // Liste des fonctions proposées (MySQL)
    private static $_arrFunctions = array(
        'math' => array(
            'ABS( % )',
            'ACOS( % )',
            'ASIN( % )',
            'ATAN( % )',
            'CEIL( % )',
            'COS( % )',
            'COT( % )',
            'DEGREES( % )',
            'EXP( % )',
            'FLOOR( % )',
            'LN( % )',
            'LOG( % )',
            'LOG( B , % )',
            'LOG2( % )',
            'LOG10( % )',
            'MOD( % , M)',
            'PI()',
            'POW( % , Y )',
            'RAND()',
            'ROUND( % )',
            'ROUND( % , D )',
            'SIGN( % )',
            'SIN( % )',
            'SQRT( % )',
            'TAN( % )',
            'TRUNCATE( % , D )'
        ),
        'date' => array(
            'DATE( % )',
            'DATEDIFF( % , D )',
            'DAY( % )',
            'DAYNAME( % )',
            'DAYOFMONTH( % )',
            'DAYOFWEEK( % )',
            'DAYOFYEAR( % )',
            'FROM_UNIXTIME( % )',
            'HOUR( % )',
            'LAST_DAY( % )',
            'MICROSECOND( % )',
            'MINUTE( % )',
            'MONTH( % )',
            'MONTHNAME( % )',
            'QUARTER( % )',
            'TIME( % )',
            'TIMEDIFF( % , T )',
            'TIMESTAMP( % )',
            'TIME_TO_SEC( % )',
            'TO_DAYS( % )',
            'UNIX_TIMESTAMP( % )',
            'WEEK( % )',
            'WEEKDAY( % )',
            'WEEKOFYEAR( % )',
            'YEAR( % )'
        ),
        'string' => array(
            'ASCII( % )',
            'CHAR( % )',
            'CHAR_LENGTH( % )',
            'CONCAT( % , str1 , str2 , . . . )',
            'CONCAT_WS( separator , % , str1 , str2 , . . . )',
            'CONV( % , from_base , to_base )',
            'HEX( % )',
            'INSERT( % , pos , len , newstr )',
            'INSTR( % , substr )',
            'LEFT( % , len )',
            'LENGTH( % )',
            'LOCATE( substr , % , pos )',
            'LOWER( % )',
            'LPAD( % , len , padstr )',
            'LTRIM( % )',
            'OCT( % )',
            'QUOTE( % )',
            'REPEAT( % , count )',
            'REPLACE( % , from_str , to_str )',
            'REVERSE( % )',
            'RIGHT( % , len )',
            'RPAD( % , len , padstr )',
            'RTRIM( % )',
            'SPACE( n )',
            'SUBSTRING( % , pos , len )',
            'TRIM( % )',
            'UNHEX( % )',
            'UPPER( % )'
        )
    );

    // Liste des types supportés
    private static $_arrTypes = array(
        'integer' => 'Nombre entier',
        'float' => 'Nombre décimal',
        'string' => 'Chaîne de caractères',
        'boolean' => 'Booléen',
        'date' => 'Date'
    );

    public static function getOperations() {
        return self::$_arrOperations;
    }

    public static function getOperation($strKey) {
        return isset(self::$_arrOperations[$strKey]) ? self::$_arrOperations[$strKey] : '';
    }

    public static function getSorts() {
        return self::$_arrSorts;
    }

    public static function getSort($strKey) {
        return isset(self::$_arrSorts[$strKey]) ? self::$_arrSorts[$strKey] : '';
    }

    public static function getCriterias() {
        return self::$_arrCriterias;
    }

    public static function getCriteria($strKey) {
        return isset(self::$_arrCriterias[$strKey]) ? self::$_arrCriterias[$strKey] : '';
    }

    public static function getTypes() {
        return self::$_arrTypes;
    }

    public static function getType($strKey) {
        return isset(self::$_arrTypes[$strKey]) ? self::$_arrTypes[$strKey] : '';
    }

    // Fonctions MySQL admises dans « Fonction appliquée », en plus de celles proposées
    private static $_arrFunctionsExtra = array(
        'ADDDATE', 'AVG', 'CAST', 'CEILING', 'COALESCE', 'COUNT', 'CURDATE', 'CURTIME', 'DATE_ADD', 'DATE_FORMAT',
        'DATE_SUB', 'FORMAT', 'GREATEST', 'GROUP_CONCAT', 'IF', 'IFNULL', 'LCASE', 'LEAST', 'MAX', 'MID', 'MIN',
        'NOW', 'NULLIF', 'POWER', 'SEC_TO_TIME', 'STR_TO_DATE', 'SUBDATE', 'SUBSTR', 'SUM', 'TIMESTAMPDIFF', 'UCASE'
    );

    // Mots-clés admis hors appel de fonction (CAST(% AS CHAR), INTERVAL 1 DAY, CASE…)
    private static $_arrFunctionKeywords = array(
        'AND', 'AS', 'BETWEEN', 'BINARY', 'CASE', 'CHAR', 'DATE', 'DATETIME', 'DAY', 'DECIMAL', 'DISTINCT', 'DIV',
        'ELSE', 'END', 'FALSE', 'HOUR', 'IN', 'INTERVAL', 'IS', 'LIKE', 'MICROSECOND', 'MINUTE', 'MOD', 'MONTH',
        'NOT', 'NULL', 'OR', 'QUARTER', 'SECOND', 'SEPARATOR', 'SIGNED', 'THEN', 'TIME', 'TRUE', 'UNSIGNED', 'WEEK',
        'WHEN', 'YEAR'
    );

    // Éléments d'une expression : espaces, %, chaîne entre apostrophes, nombre, identifiant,
    // opérateurs et ponctuation. Commun au contrôle (isFunctionAllowed) et à l'application
    // (applyFunction) : ce qui est contrôlé comme une chaîne est aussi traité comme une chaîne.
    private static $_strFunctionTokens = '/\G(?:(\s+)|(%)|(\'(?:[^\'\\\\]|\\\\.)*\')|(\d+(?:\.\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|([-+*\/(),<>=!]))/';

    /**
     * Expression de « Fonction appliquée » acceptable ?
     *
     * Elle entre telle quelle dans la clause SELECT et doit rester dans la limite des
     * champs de la métabase. Seuls sont admis le marqueur %, des littéraux (nombres, chaînes
     * entre apostrophes), des opérateurs, des parenthèses et virgules, des appels de
     * fonctions connues et quelques mots-clés : aucun nom de colonne ou de table, aucun
     * point, backtick, guillemet, commentaire ni point-virgule.
     *
     * Dans une chaîne, le signe % est un caractère ordinaire (DATE_FORMAT(%, '%d/%m/%Y')) :
     * applyFunction() n'y place rien.
     *
     * @param string $strFunction expression saisie
     * @return boolean true si l'expression est admise (vide comprise)
     */

    public static function isFunctionAllowed($strFunction)
    {
        if (!is_string($strFunction) || strlen($strFunction) > 1000) return false;

        $arrFunctions = self::$_arrFunctionsExtra;
        foreach(self::$_arrFunctions as $arrList) foreach($arrList as $strModel) $arrFunctions[] = strtoupper(trim(strtok($strModel, '(')));

        $intPos = 0;
        $intLen = strlen($strFunction);
        $strPrevOp = '';
        while ($intPos < $intLen)
        {
            if (!preg_match(self::$_strFunctionTokens, $strFunction, $arrMatch, 0, $intPos)) return false;

            if (isset($arrMatch[5]) && $arrMatch[5] !== '')
            {
                $strWord = strtoupper($arrMatch[5]);
                $booCall = (bool) preg_match('/\G\s*\(/', $strFunction, $arrNext, 0, $intPos + strlen($arrMatch[0]));
                if (!($booCall && in_array($strWord, $arrFunctions, true)) && !in_array($strWord, self::$_arrFunctionKeywords, true)) return false;
            }

            // Deux opérateurs accolés formant un commentaire (--, /*, */)
            $strOp = isset($arrMatch[6]) ? $arrMatch[6] : '';
            if ($strOp !== '' && in_array($strPrevOp.$strOp, array('--', '/*', '*/'), true)) return false;
            $strPrevOp = $strOp;

            $intPos += strlen($arrMatch[0]);
        }

        return true;
    }

    /**
     * Applique une expression de « Fonction appliquée » à une expression SQL : le marqueur %
     * est remplacé, sauf à l'intérieur d'une chaîne, où il reste un signe %.
     *
     * Le résultat reste une expression SQL complète, chaînes de la fonction comprises.
     * @param string $strFunction expression, déjà contrôlée par isFunctionAllowed()
     * @param string $strSql expression SQL à placer
     * @param boolean $booFormat true si le résultat passe par ploopi\sqlformat (clauses SELECT, WHERE) : signe % doublé dans les chaînes
     * @return string expression SQL
     */

    public static function applyFunction($strFunction, $strSql, $booFormat = false)
    {
        return preg_replace_callback(self::$_strFunctionTokens, function($arrMatch) use ($strSql, $booFormat) {
            if ($arrMatch[0] === '%') return $strSql;

            return $booFormat ? str_replace('%', '%%', $arrMatch[0]) : $arrMatch[0];
        }, $strFunction);
    }

    public static function getFunctions($strKey) {
        return self::$_arrFunctions[$strKey];
    }

    public static function getBasicType($strMySqlType)
    {
        $strMySqlType = strtolower($strMySqlType);
        $strBasicType = 'string';

        if (strstr($strMySqlType,'double') || strstr($strMySqlType,'float')) $strBasicType = 'float';
        elseif (strstr($strMySqlType,'tinyint(1)')) $strBasicType = 'boolean';
        elseif (strstr($strMySqlType,'int')) $strBasicType = 'integer';
        elseif (strstr($strMySqlType,'char')) $strBasicType = 'string';
        elseif (strstr($strMySqlType,'date')) $strBasicType = 'date';

        return $strBasicType;
    }


    public static function getData($strWsId, $arrParams, $strFormat = 'raw', $strDbreportCode = '')
    {
        global $objCache;

        // ws_id et code arrivent de $_REQUEST : un « ws_id[]=x » donnerait un tableau,
        // qui ferait échouer add_where puis str::htmlentities (TypeError, 500)
        if (!is_string($strWsId) || empty($strWsId)) ploopi\system::kill("Requête non fournie");
        if (!is_string($strDbreportCode)) ploopi\system::kill("Code invalide");

        include_once './modules/dbreport/classes/class_dbreport_query.php';

        $objDOC = new ploopi\data_object_collection('dbreport_query');
        $objDOC->add_where('ws_id = %s', $strWsId);
        $objDOC->add_where('ws_activated = 1');
        $arrQueries = $objDOC->get_objects();

        if (sizeof($arrQueries) != 1) ploopi\system::kill('Identifiant &laquo; '.ploopi\str::htmlentities($strWsId).' &raquo; incorrect');

        $objDbrQuery = $arrQueries[0];
        $row = $objDbrQuery->fields;

        /**
         * Code et adresse IP contrôlés avant la lecture du cache : un résultat mis en cache
         * pour un client autorisé était servi à tout client envoyant les mêmes paramètres.
         * hash_equals : en comparaison souple, « 1e3 » == « 1000 ».
         */
        if ($row['ws_code'] != '' && !hash_equals((string)$row['ws_code'], (string)$strDbreportCode)) ploopi\system::kill("Code invalide");

        // Lecture de l'IP du client (c'est un tableau il peut en avoir plusieurs à cause notamment des proxies)
        $arrRemoteIp = $_SESSION['ploopi']['remote_ip'];

        if ($row['ws_ip'] != '' && !in_array($row['ws_ip'], $arrRemoteIp)) ploopi\system::kill("Adresse IP invalide");

        // Récupération du paramètre de durée de cache
        $intCacheLifetime = ploopi\param::get('dbreport_cache_lifetime', ploopi\module::getid('dbreport')); // Attention, ici on prend le premier module trouvé, ne fonctionne pas en multi-instance !

        // Instanciation du cache (clés comprises : « a=1&b=2 » et « a=2&b=1 » ne partagent plus leur résultat)
        $objCache = new ploopi\cache($strWsId.','.md5(serialize($arrParams)), $intCacheLifetime);

        // Lecture du cache, présent ?
        if (!$mixedVar = $objCache->get_var())
        {
            set_time_limit(300);

            $mixedVar = null;

            // Génération de la requête SQL
            if (!$objDbrQuery->generate($arrParams)) ploopi\system::kill();

            // Exécution de la requête et stockage du résultat
            if ($strFormat != 'sql') $objDbrQuery->exec($intCacheLifetime);

            switch($strFormat)
            {
                case 'sql':
                    $mixedVar = $objDbrQuery->getquery();
                break;

                case 'html':
                    $mixedVar = '
                        <html><style>
                        body {font: 11px Verdana,Tahoma,Arial,sans-serif;}
                        table {padding:0px;margin:2px;border:1px solid #c0c0c0;border-collapse:collapse;}
                        td, th {padding:2px 4px;border:1px solid #888;}
                        th {background-color:#ddd;}
                        </style><body>
                    '.ploopi\arr::tohtml($objDbrQuery->getresult()).'</body></html>';
                break;

                case 'xls':
                    $mixedVar = ploopi\arr::toexcel($objDbrQuery->getresult(), true, 'dbreport.xls', 'query', null, array('writer' => 'excel5'));
                break;

                case 'xlsx':
                    $mixedVar = ploopi\arr::toexcel($objDbrQuery->getresult(), true, 'dbreport.xlsx', 'query', null, array('writer' => 'excel2007'));
                break;

                case 'sxc':
                case 'ods':
                    $mixedVar = ploopi\arr::toexcel($objDbrQuery->getresult(), true, 'dbreport.ods', 'query', null, array('writer' => 'ods'));
                break;

                case 'pdf':
                    // Génération du fichier XLSX
                    $strXlsContent = ploopi\arr::toexcel($objDbrQuery->getresult(), true,  'dbreport.xlsx', 'query', null, array('writer' => 'excel2007'));

                    // Instanciation du convertisseur ODF
                    $objOdfConverter = new ploopi\uno_converter(ploopi\param::get('system_webservice_jodconverter', ploopi\module::getid('system')));

                    switch($strFormat)
                    {
                        case 'pdf':
                            $strOuputMime = 'application/pdf';
                        break;

                        case 'sxc':
                            $strOuputMime = 'application/vnd.sun.xml.calc';
                        break;

                        case 'ods':
                            $strOuputMime = 'application/vnd.oasis.opendocument.spreadsheet';
                        break;
                    }

                    // Conversion du document dans le format sélectionné
                    $mixedVar = $objOdfConverter->convert($strXlsContent, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $strOuputMime);
                break;

                case 'csv':
                    $mixedVar = ploopi\arr::tocsv($objDbrQuery->getresult());
                break;

                case 'json':
                    $mixedVar = ploopi\arr::tojson($objDbrQuery->getresult());
                break;

                case 'json_opt':
                    $mixedVar = ploopi\arr::tojson($objDbrQuery->getresult_opt());
                break;

                case 'xml':
                    $mixedVar = ploopi\arr::toxml($objDbrQuery->getresult());
                break;

                case 'ser':
                    $mixedVar = serialize($objDbrQuery->getresult());
                break;

                case 'raw':
                    $mixedVar = $objDbrQuery->getresult();
                break;

                default:
                case 'txt':
                    $mixedVar = print_r($objDbrQuery->getresult(), true);
                break;

            }

            // Sauvegarde de la variable en cache
            $objCache->save_var($mixedVar);
        }

        return $mixedVar;
    }




    /**
     * Retourne les infos de la table
     * @param string $strTableName nom de la table
     * @return array
     */
    public static function getTableInfo($strTableName) {

        $objQuery = new ploopi\query_select();
        $objQuery->add_raw("SHOW TABLE STATUS WHERE name = %s", $strTableName);
        $objRs = $objQuery->execute();

        // Table existe ?
        if ($objRs->numrows()) {

            $rowInfo = $objRs->fetchrow();

            $objQuery = new ploopi\query_select();
            $objQuery->add_raw("SHOW INDEX FROM %r WHERE Key_name = 'PRIMARY'", $strTableName);
            $objRs = $objQuery->execute();
            $rowInfo['Primary'] = '';

            while ($row = $objRs->fetchrow()) {
                if ($rowInfo['Primary'] != '') $rowInfo['Primary'] .= ',';
                $rowInfo['Primary'] = $row['Column_name'];
            }

            return $rowInfo;
        }
        else return false;

    }

    /**
     * Retourne les champs de la table
     * @param string $strTableName nom de la table
     * @return array
     */
    public static function getTableFields($strTableName) {

        $arrFields = array();

        $objQuery = new ploopi\query_select();
        $objQuery->add_raw("SHOW FULL COLUMNS FROM `%r`", $strTableName);
        $objRs = $objQuery->execute();
        while ($row = $objRs->fetchrow()) $arrFields[$row['Field']] = $row;

        return $arrFields;
    }

    /**
     * Retourne les indexes de la table
     * @param string $strTableName nom de la table
     * @return array
     */
    public static function getTableIndexes($strTableName) {

        $arrIndexes = array();

        $objQuery = new ploopi\query_select();
        $objQuery->add_raw("SHOW INDEX FROM `%r`", $strTableName);
        $objRs = $objQuery->execute();
        while ($row = $objRs->fetchrow()) $arrIndexes[$row['Column_name']] = $row;

        return $arrIndexes;
    }


    /**
     * Avant l'insertion d'un enregistrement : colonnes non renseignées complétées par leur
     * valeur par défaut (data_object::init_description). Sans cela, en SQL strict (défaut
     * de MariaDB), l'INSERT d'une requête, d'un champ, d'une table ou d'une relation
     * échouait sur la première colonne NOT NULL sans défaut, sans message à l'écran.
     *
     * @param ploopi\data_object $objRecord enregistrement
     */
    public static function defaults($objRecord)
    {
        if (!$objRecord->isnew()) return;

        $arrFields = $objRecord->fields;
        $objRecord->init_description();
        $objRecord->fields = array_merge($objRecord->fields, $arrFields);
    }

    /**
     * Attributs d'un élément qui appelle une action de include/functions.js
     * (ploopi.actions, js/actions.js du socle) : aucun gestionnaire en ligne, CSP stricte
     *
     * @param string $strAction nom de l'action (ploopi.actions.<nom>)
     * @param array $arrArgs arguments transmis à l'action
     * @return string attributs HTML, échappés
     */
    public static function action($strAction, $arrArgs = array())
    {
        return 'data-ploopi-action="'.ploopi\str::htmlentities($strAction).'"'
            .(empty($arrArgs) ? '' : ' data-ploopi-args="'.ploopi\str::htmlentities(json_encode(array_values($arrArgs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'"');
    }

    /**
     * Attributs d'un lien ou d'un bouton qui ouvre le graphique d'une requête
     *
     * @param int $intQueryId requête
     * @param int $intWidth largeur du graphique
     * @param int $intHeight hauteur du graphique
     * @return string attributs HTML
     */
    public static function chartwin($intQueryId, $intWidth, $intHeight)
    {
        return self::action('dbreport_openwin', array(
            ploopi\crypt::urlencode('admin-light.php?ploopi_op=dbreport_chart_generate&dbreport_query_id='.intval($intQueryId)),
            intval($intWidth) + 20,
            intval($intHeight) + 30
        ));
    }

}
