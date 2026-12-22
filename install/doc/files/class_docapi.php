<?php
include_once './modules/doc/class_docfile.php';
include_once './modules/doc/class_docfiledraft.php';
include_once './modules/doc/class_docfolder.php';

// http://<hote>/wsdoc/test?ploopi_login=<identifiant>&ploopi_password=<mot de passe>
// http://<hote>/wsdoc/list_modules?ploopi_login=<identifiant>&ploopi_password=<mot de passe>
// http://<hote>/wsdoc/list_content?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6
// http://<hote>/wsdoc/list_content?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&folder_id=1
// http://<hote>/wsdoc/create_folder?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&folder_id=1&folder_name=prive&folder_type=private
// http://<hote>/wsdoc/delete_folder?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&folder_id=73
// http://<hote>/wsdoc/put_file?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&folder_id=1&file_name=test.txt&base64=NDM1OTI5NTE4NCAvIG5pbmljZTA4MDQK&crc32=943997913
// http://<hote>/wsdoc/get_file?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&file_md5id=749f97f451fd11c059d5eeb05a2e8c6e
// http://<hote>/wsdoc/delete_file?ploopi_login=<identifiant>&ploopi_password=<mot de passe>&module_id=6&file_md5id=749f97f451fd11c059d5eeb05a2e8c6e

/**
 * Une écriture (create_folder, delete_folder, put_file, delete_file) est acceptée si la
 * requête s'identifie elle-même (ploopi_login / ploopi_password, comme ci-dessus), ou si
 * elle est envoyée en POST avec un jeton anti-CSRF valide (ploopi_env) par une session
 * ouverte. Le cookie de session seul ne suffit pas, et une demande émise par un autre
 * site est toujours refusée (docapi::_isWriteRequestAllowed).
 */

/**
 * Non géré :
 * - Abonnements
 * - Partages
 * - Validateurs
 * - Brouillons
 * - Versions
 */

class docapi {

    /**
     * Liste des codes d'erreur
     */

    const _ERROR_ACTION_NOT_FOUND = 1;
    const _ERROR_PARAMETER_NOT_FOUND = 2;
    const _ERROR_FILE_NOT_FOUND_DB = 10;
    const _ERROR_FILE_NOT_FOUND_FS = 11;
    const _ERROR_FILE_CHECKSUM = 12;
    const _ERROR_FILE_NOT_WRITABLE = 13;
    const _ERROR_FOLDER_NOT_FOUND = 20;
    const _ERROR_FOLDER_NOT_WRITABLE = 21;
    const _ERROR_FOLDER_NOT_EMPTY = 22;
    const _ERROR_REQUEST_NOT_ALLOWED = 97;
    const _ERROR_USER_NOT_ALLOWED = 98;
    const _ERROR_USER_NOT_CONNECTED = 99;

    /**
     * Liste des messages d'erreur
     */

    private static $_arrErrMsg = array(
        self::_ERROR_ACTION_NOT_FOUND => "L'action demandée n'existe pas",
        self::_ERROR_PARAMETER_NOT_FOUND => "Il manque au moins un paramètre",
        self::_ERROR_FILE_NOT_FOUND_DB => "Fichier non trouvé dans la base de données",
        self::_ERROR_FILE_NOT_FOUND_FS => "Fichier non trouvé sur le système de fichiers",
        self::_ERROR_FILE_CHECKSUM => "Erreur dans la vérification de la somme de contrôle lors du transfert des données",
        self::_ERROR_FILE_NOT_WRITABLE => "Impossible d'écrire ou modifier ce fichier",
        self::_ERROR_FOLDER_NOT_FOUND => "Dossier non trouvé",
        self::_ERROR_FOLDER_NOT_WRITABLE => "Impossible d'écrire ou modifier ce dossier",
        self::_ERROR_FOLDER_NOT_EMPTY => "Dossier non vide",
        self::_ERROR_REQUEST_NOT_ALLOWED => "Requête refusée : une écriture s'identifie dans la requête, ou s'envoie en POST avec un jeton",
        self::_ERROR_USER_NOT_ALLOWED => "Utilisateur non autorisé",
        self::_ERROR_USER_NOT_CONNECTED => "Aucun utilisateur connecté",
    );

    /**
     * Structure de retour
     */

    private $_arrResult = array();

    /**
     * Constructeur privé (singleton)
     */

    private function __construct() {

        $this->_arrResult = array(
            'method_called' => '',
            'error' => false,
            'error_code' => 0,
            'error_msg' => '',
            'data' => null
        );

    }

    /**
     * Crée/retourne le singleton
     */

    static public function getInstance()
    {
        static $objSingleton = null;

        if ($objSingleton === null) $objSingleton = new self();

        return $objSingleton;
    }

    /**
     * Convertit une action en nom de méthode
     */

    private function _getMethodNameFromOp($op) {
        $arrComp = explode('_', $op);
        return 'action'.implode('', array_map('ucfirst', $arrComp));
    }

    /**
     * Exécute une action du webservice
     */

    public function launch($arrRequest) {

        if (!$_SESSION['ploopi']['connected']) {
            $this->_setError(self::_ERROR_USER_NOT_CONNECTED);
            return $this;
        }

        // Lecture action
        $strAction = isset($arrRequest['op']) ? $arrRequest['op'] : '';
        unset($arrRequest['op']);

        if (method_exists($this, $strMethod = $this->_getMethodNameFromOp($strAction))) {
            $this->_arrResult['method_called'] = $strMethod;

            // Les noms de méthode ne sont pas sensibles à la casse : la comparaison non plus
            if (in_array(strtolower($strMethod), self::$_arrWriteMethods, true) && !$this->_isWriteRequestAllowed()) {
                $this->_setError(self::_ERROR_REQUEST_NOT_ALLOWED);
                return $this;
            }

            $this->$strMethod($arrRequest);
        }
        else $this->_setError(self::_ERROR_ACTION_NOT_FOUND);

        return $this;
    }

    /**
     * Méthodes qui écrivent (noms en minuscules)
     */

    private static $_arrWriteMethods = array('actionputfile', 'actiondeletefile', 'actioncreatefolder', 'actiondeletefolder');

    /**
     * Indique si la requête peut écrire.
     *
     * Une écriture est admise :
     *   à l'instant) : elle ne doit rien au cookie ;
     * - sinon, en POST et avec un jeton anti-CSRF valide (ploopi_env), comme toute
     *   opération du backoffice.
     * Dans tous les cas, une demande que le navigateur déclare venir d'un autre site est
     * refusée.
     */

    private function _isWriteRequestAllowed() {

        if (ploopi\loader::requeteetrangere()) {
            ploopi\error::syslog(LOG_WARNING, 'wsdoc : écriture refusée, demande émise par un autre site');
            return false;
        }

        if (ploopi\loader::loginrequete()) return true;

        return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && ploopi\loader::checktoken();
    }

    /**
     * Met à jour le code d'erreur à retourner
     */

    private function _setError($intErrorCode) {
        $this->_arrResult['error'] = true;
        $this->_arrResult['error_code'] = $intErrorCode;
        $this->_arrResult['error_msg'] = self::$_arrErrMsg[$intErrorCode];

        return $this;
    }

    /**
     * Met à jour les données à retourner
     */

    private function _setData($arrData = array()) {
        $this->_arrResult['data'] = $arrData;

        return $this;
    }

    /**
     * Retourne le résultat de l'action demandée
     */

    public function getResult() {
        return (object) $this->_arrResult;
    }

    /**
     * Imprime le résultat dans la sortie standard au format JSON
     */

    public function printResult($strFormat = 'json') {
        // Nettoyage du buffer
        // ploopi\buffer::clean();

        switch($strFormat) {
            case 'internal':
                ploopi\output::print_r($this->getResult());
            break;

            case 'json':
            default:
                header('Content-disposition: inline; filename="wsdoc.json"');
                // Les données sont déjà en UTF-8 : pas de seconde conversion
                ploopi\str::print_json($this->getResult(), false, false);
            break;
        }
    }

    /**
     * Vérification du module_id et du rôle de l'utilisateur
     */

    private function _isAllowed($arrParams) {

        if (empty($arrParams['module_id']) || !is_numeric($arrParams['module_id'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return false;
        }

        if (!ploopi\acl::isactionallowed(_DOC_ACTION_WEBSERVICE, -1, (int) $arrParams['module_id'])) {
            $this->_setError(self::_ERROR_USER_NOT_ALLOWED);
            return false;
        }

        return true;
    }

    /**
     * Retourne la liste des instances du module DOC
     */

    public function actionListModules($arrParams) {

        $objQuery = new ploopi\query_select();
        $objQuery->add_select('m.*');
        $objQuery->add_from('ploopi_module m');
        $objQuery->add_innerjoin('ploopi_module_type mt ON mt.id = m.id_module_type');
        $objQuery->add_where('mt.label = %s', 'doc');
        $objRs = $objQuery->execute();
        $arrData = array();
        while ($row = $objRs->fetchrow()) {
            // Vérification des autorisations d'accès au webservice
            if (ploopi\acl::isactionallowed(_DOC_ACTION_WEBSERVICE, -1, $row['id'])) $arrData[] = $row;
        }

        $this->_setData($arrData);

        return $this;
    }

    /**
     * Retourne le contenu d'un dossier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - folder_id (optionnel, racine par défaut)
     */
    public function actionListContent($arrParams) {

        $db = ploopi\db::get();

        if (!$this->_isAllowed($arrParams)) return $this;

        // Vérification des paramètres
        $intModuleId = (int) $arrParams['module_id'];
        $intFolderId = isset($arrParams['folder_id']) ? intval($arrParams['folder_id']) : 0;

        // Le dossier demandé doit appartenir à l'instance et être visible de l'utilisateur :
        // la liste des fichiers ne filtre que sur l'instance et le dossier
        if ($intFolderId) {
            $objDocFolder = new docfolder();
            if (!$objDocFolder->open($intFolderId) || !doc_folder_isenabled($objDocFolder->fields, $intModuleId)) {
                $this->_setError(self::_ERROR_FOLDER_NOT_FOUND);
                return $this;
            }
        }

        // Chargement workflow
        doc_getvalidation($intModuleId);
        $wf_validator = in_array($intFolderId, $_SESSION['doc'][$intModuleId]['validation']['folders']);

        // Chargement partages
        doc_getshare($intModuleId);

        // Construction de la requête SQL des DOSSIERS
        $arrWhere = array();

        // Module
        $arrWhere['module'] = "f.id_module = {$intModuleId}";
        // Dossier
        $arrWhere['folder'] = "f.id_folder = {$intFolderId}";

        // Utilisateur "standard"
        if (!$wf_validator && !ploopi\acl::isadmin() && !ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $intModuleId))
        {
            // Publié (ou propriétaire)
            $arrWhere['published'] = '('.doc_folder_getsqlpublished($intModuleId)." OR f.id_user = {$_SESSION['ploopi']['userid']})";

            // Prioriétaire
            $arrWhere['visibility']['user'] = "f.id_user = {$_SESSION['ploopi']['userid']}";
            // Partagé
            if (!empty($_SESSION['doc'][$intModuleId]['share']['folders'])) $arrWhere['visibility']['shared'] = "(f.foldertype = 'shared' AND f.id IN (".implode(',', $_SESSION['doc'][$intModuleId]['share']['folders'])."))";
            // Public
            $arrWhere['visibility']['public'] = "(f.foldertype = 'public' AND f.id_workspace IN (".ploopi\system::viewworkspaces($intModuleId)."))";

            // Synthèse visibilité
            $arrWhere['visibility'] = '('.implode(' OR ', $arrWhere['visibility']).')';
        }

        $strWhere = implode(' AND ', $arrWhere);

        $sql = "
            SELECT      f.*,
                        u.id as user_id,
                        u.login,
                        u.lastname,
                        u.firstname,
                        w.id as workspace_id,
                        w.label

            FROM        ploopi_mod_doc_folder f

            LEFT JOIN   ploopi_user u
            ON          f.id_user = u.id

            LEFT JOIN   ploopi_workspace w
            ON          f.id_workspace = w.id

            LEFT JOIN   ploopi_mod_doc_folder f_val
            ON          f_val.id = f.waiting_validation

            WHERE  {$strWhere}
        ";

        $rs_folders = $db->query($sql);

        // Construction de la requête SQL des FICHIERS
        $arrWhere = array();

        // Module
        $arrWhere['module'] = "f.id_module = {$intModuleId}";

        // Dossier : /!\ l'admin system voit tous les fichiers dans 'racine'
        $arrWhere['folder'] = ($intFolderId || ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $intModuleId)) ? "f.id_folder = {$intFolderId}" : "f.id_folder = {$intFolderId} AND f.id_user = {$_SESSION['ploopi']['userid']}";

        $strWhere = implode(' AND ', $arrWhere);

        $sql = "
            SELECT      f.*,
                        u.id as user_id,
                        u.login,
                        u.lastname,
                        u.firstname,
                        w.id as workspace_id,
                        w.label,
                        e.filetype

            FROM        ploopi_mod_doc_file f

            LEFT JOIN   ploopi_user u
            ON          f.id_user = u.id

            LEFT JOIN   ploopi_workspace w
            ON          f.id_workspace = w.id

            LEFT JOIN   ploopi_mimetype e
            ON          e.ext = f.extension

            WHERE   {$strWhere}
        ";

        $rs_files = $db->query($sql);

        $this->_setData(array(
            'folders' => $db->getarray($rs_folders),
            'files' => $db->getarray($rs_files)
        ));

        return $this;
    }

    /**
     * Dépose un fichier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - folder_id
     * - file_name
     * - file_description
     * - file_readonly
     * - base64
     * - crc32
     * Retour : file_id, file_md5id et draft (true si le fichier attend une validation :
     * les identifiants sont alors ceux du brouillon)
     */

    public function actionPutFile($arrParams) {

        if (!$this->_isAllowed($arrParams)) return $this;

        if (empty($arrParams['file_name'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        if (empty($arrParams['base64'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        $intModuleId = (int) $arrParams['module_id'];
        $intFolderId = isset($arrParams['folder_id']) && is_numeric($arrParams['folder_id']) ? (int) $arrParams['folder_id'] : 0;

        $objDocFolder = new docfolder();

        // Racine ?
        if (empty($intFolderId)) $objDocFolder->init_description();
        else {
            // Vérification de l'existence du dossier
            if (!$objDocFolder->open($intFolderId)) {
                $this->_setError(self::_ERROR_FOLDER_NOT_FOUND);
                return $this;
            }
        }

        // Dossier accessible ? (de l'instance, visible et ouvert en écriture)
        if (doc_folder_contentisreadonly($objDocFolder->fields, _DOC_ACTION_ADDFILE, $intModuleId)) {
            $this->_setError(self::_ERROR_FOLDER_NOT_WRITABLE);
            return $this;
        }


        // Décodage du contenu
        $strContent = base64_decode($arrParams['base64']);

        // Vérification du checksum
        if (isset($arrParams['crc32']) && $arrParams['crc32'] != crc32($strContent)) {
            $this->_setError(self::_ERROR_FILE_CHECKSUM);
            return $this;
        }

        // Création d'un fichier temporaire pour l'import
        file_put_contents($tmpfname = tempnam(sys_get_temp_dir(), 'wsdoc'), $strContent);

        if (!is_readable($tmpfname)) {
            $this->_setError(self::_ERROR_FILE_NOT_WRITABLE);
            return $this;
        }

        // Dossier à validateurs : le fichier attend leur accord dans un brouillon, comme par le formulaire
        $arrWorkflow = doc_getworkflow($intFolderId, $intModuleId);

        $objDocFile = $arrWorkflow['draft'] ? new docfiledraft() : new docfile();
        $objDocFile->fields['description'] = isset($arrParams['file_description']) ? $arrParams['file_description'] : '';
        $objDocFile->fields['readonly'] = empty($arrParams['file_readonly']) ? 0 : 1;
        $objDocFile->fields['id_folder'] = $intFolderId;
        $objDocFile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];
        $objDocFile->tmpfile = $tmpfname;
        $objDocFile->fields['name'] = $arrParams['file_name'];
        $objDocFile->fields['size'] = filesize($tmpfname);
        $objDocFile->setuwm();
        $objDocFile->fields['id_module'] = $intModuleId;

        $error = $objDocFile->save();

        // Déplacé par save() ; s'il ne l'a pas été (erreur), il ne reste pas dans le dossier temporaire
        if (file_exists($tmpfname)) unlink($tmpfname);

        if ($error) {
            $this->_setError(self::_ERROR_FILE_NOT_WRITABLE);
            return $this;
        }

        $this->_setData(array(
            'file_id' => $objDocFile->fields['id'],
            'file_md5id' => $objDocFile->fields['md5id'],
            'draft' => $arrWorkflow['draft']
        ));

        if ($arrWorkflow['draft']) doc_sendvalidation('document', $objDocFile->fields['name'], $objDocFile->fields['md5id'], $arrWorkflow['users'], $intModuleId);

        return $this;
    }

    /**
     * Supprime un fichier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - file_md5id
     */

    public function actionDeleteFile($arrParams) {

        if (!$this->_isAllowed($arrParams)) return $this;

        if (empty($arrParams['file_md5id'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        $objDocFile = new docfile();

        // Vérification d'existence du fichier dans la DB
        if (!$objDocFile->openmd5($arrParams['file_md5id'])) {
            $this->_setError(self::_ERROR_FILE_NOT_FOUND_DB);
            return $this;
        }

        // Vérification d'existence du fichier sur le FS
        if (!file_exists($objDocFile->getfilepath())) {
            $this->_setError(self::_ERROR_FILE_NOT_FOUND_FS);
            return $this;
        }

        // Le refus interrompt l'action
        if (doc_file_isreadonly($objDocFile->fields, _DOC_ACTION_DELETEFILE, (int) $arrParams['module_id'])) {
            $this->_setError(self::_ERROR_FILE_NOT_WRITABLE);
            return $this;
        }

        $objDocFile->delete();

        return $this;
    }

    /**
     * Retourne un fichier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - file_md5id
     */

    public function actionGetFile($arrParams) {

        if (!$this->_isAllowed($arrParams)) return $this;

        if (empty($arrParams['file_md5id'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        $objDocFile = new docfile();

        // Vérification d'existence du fichier dans la DB
        // Le fichier doit appartenir à l'instance et être visible de l'utilisateur
        if (!$objDocFile->openmd5($arrParams['file_md5id']) || !doc_file_isenabled($objDocFile->fields, (int) $arrParams['module_id'])) {
            $this->_setError(self::_ERROR_FILE_NOT_FOUND_DB);
            return $this;
        }

        // Vérification d'existence du fichier sur le FS
        if (!file_exists($objDocFile->getfilepath())) {
            $this->_setError(self::_ERROR_FILE_NOT_FOUND_FS);
            return $this;
        }

        $strContent = file_get_contents($objDocFile->getfilepath());

        $this->_setData(
            $objDocFile->fields + array('base64' => base64_encode($strContent), 'crc32' => crc32($strContent))
        );

        return $this;
    }

    /**
     * Crée un dossier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - folder_id : dossier parent
     * - folder_name : nom du dossier
     * - folder_description : description du dossier
     * - folder_type (optionnel) : type de dossier (public, private), public par défaut
     * - folder_readonly (optionnel) : 0/1
     * Retour : folder_id et draft (true si le dossier attend une validation)
     *
     */

    public function actionCreateFolder($arrParams) {

        if (!$this->_isAllowed($arrParams)) return $this;

        if (empty($arrParams['folder_name'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        $intModuleId = (int) $arrParams['module_id'];
        $intFolderId = isset($arrParams['folder_id']) && is_numeric($arrParams['folder_id']) ? (int) $arrParams['folder_id'] : 0;

        $objParentFolder = new docfolder();

        // Racine ?
        if (empty($intFolderId)) $objParentFolder->init_description();
        else {
            // Vérification de l'existence du dossier
            if (!$objParentFolder->open($intFolderId)) {
                $this->_setError(self::_ERROR_FOLDER_NOT_FOUND);
                return $this;
            }
        }

        // L'utilisateur peut écrire dans ce dossier ? (de l'instance, visible et ouvert en écriture)
        if (!doc_folder_contentisreadonly($objParentFolder->fields, _DOC_ACTION_ADDFOLDER, $intModuleId)) {

            $objDocFolder = new docfolder();
            $objDocFolder->fields['id_folder'] = $intFolderId;
            $objDocFolder->fields['name'] = $arrParams['folder_name'];
            $objDocFolder->fields['description'] = isset($arrParams['folder_description']) ? $arrParams['folder_description'] : '';
            $objDocFolder->fields['readonly'] = empty($arrParams['folder_readonly']) ? 0 : 1;
            $objDocFolder->fields['foldertype'] = isset($arrParams['folder_type']) && in_array($arrParams['folder_type'], array('public', 'private')) ? $arrParams['folder_type'] : 'public';
            $objDocFolder->setuwm();
            $objDocFolder->fields['id_module'] = $intModuleId;

            // Dossier à validateurs, ou lui-même en attente : mêmes règles que le formulaire (doc_foldersave)
            $arrWorkflow = doc_getworkflow($intFolderId, $intModuleId);
            if ($arrWorkflow['draft']) $objDocFolder->fields['published'] = 0;
            elseif ($intFolderId) {
                if ($objParentFolder->fields['waiting_validation'] > 0) $objDocFolder->fields['waiting_validation'] = $objParentFolder->fields['waiting_validation'];
                if (!$objParentFolder->fields['published']) $objDocFolder->fields['waiting_validation'] = $objParentFolder->fields['id'];
            }

            $this->_setData(array(
                'folder_id' => $objDocFolder->save(),
                'draft' => $arrWorkflow['draft']
            ));

            if ($arrWorkflow['draft']) doc_sendvalidation('dossier', $objDocFolder->fields['name'], $intFolderId, $arrWorkflow['users'], $intModuleId);

        }
        else {
            $this->_setError(self::_ERROR_FOLDER_NOT_WRITABLE);
            return $this;
        }

        return $this;
    }

    /**
     * Supprime un dossier
     * Paramètres :
     * - module_id (voir actionListModules)
     * - folder_id : dossier à supprimer
     */

    public function actionDeleteFolder($arrParams) {

        if (!$this->_isAllowed($arrParams)) return $this;

        if (empty($arrParams['folder_id']) || !is_numeric($arrParams['folder_id'])) {
            $this->_setError(self::_ERROR_PARAMETER_NOT_FOUND);
            return $this;
        }

        $intModuleId = (int) $arrParams['module_id'];

        $objDocFolder = new docfolder();

        // Vérification que dossier existe (lu dans la requête reçue, GET ou POST)
        if (!$objDocFolder->open((int) $arrParams['folder_id'])) {
            $this->_setError(self::_ERROR_FOLDER_NOT_FOUND);
            return $this;
        }

        // Vérification que dossier modifiable
        if (doc_folder_isreadonly($objDocFolder->fields, _DOC_ACTION_DELETEFOLDER, $intModuleId)) {
            $this->_setError(self::_ERROR_FOLDER_NOT_WRITABLE);
            return $this;
        }

        // Vérification que dossier vide (ou droit spécial)
        if ($objDocFolder->fields['nbelements'] > 0 && !ploopi\acl::isadmin() && !ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $intModuleId)) {
            $this->_setError(self::_ERROR_FOLDER_NOT_EMPTY);
            return $this;
        }

        $objDocFolder->delete();

        return $this;
    }
}

?>
