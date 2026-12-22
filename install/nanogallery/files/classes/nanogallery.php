<?php
/**
 * Classe des galeries photo nanogallery
 *
 * @author JPP
 * @copyright DSIC/SGAMI-EST
 */

namespace ploopi\nanogallery;
use ploopi;
use ploopi\nanogallery\img;

class nanogallery extends ploopi\data_object {

	const ACTION_ANY        	= -1;	// Action : Une au moins
	const ACTION_CREATE     	= 10;	// Action : Ajouter une news
	const ACTION_MODIFY     	= 20;	// Action : Modifier une news
	const ACTION_DELETE     	= 30;	// Action : Supprimer une news
	const ACTION_DESCRIPTION	= 40;	// Action : Modifier titre et description des photos
	const OBJECT_NANOGAL    	= 1;	// Objet NanoGallery

	/**
	 * Champs que les formulaires enregistrent, avec leur type (cf. fieldvalue)
	 */
	const FIELDS = array(
		'label' => 'text', 'description' => 'text', 'id_folder' => 'int', 'useAlbums' => 'int', 'flatAlbums' => 'int',
		'frameBgColor' => 'color', 'frameBorderColor' => 'color', 'frameBorderVertical' => 'int', 'frameBorderHorizontal' => 'int',
		'frameBorderRadius' => 'int', 'frameInternalVertical' => 'int', 'frameInternalHorizontal' => 'int',
		'frameExternalVertical' => 'int', 'frameExternalHorizontal' => 'int', 'galleryLayout' => 'word',
		'thumbnailOpenImage' => 'int', 'thumbnailWidth' => 'word', 'thumbnailHeight' => 'word',
		'thumbnailBorderVertical' => 'int', 'thumbnailBorderHorizontal' => 'int', 'thumbnailBorderColor' => 'color',
		'thumbnailBgColor' => 'color', 'galleryDisplayMode' => 'word', 'galleryMaxRows' => 'int',
		'galleryDisplayMoreStep' => 'int', 'galleryLastRowFull' => 'int', 'galleryPaginationMode' => 'word',
		'thumbnailDisplayTransition' => 'word', 'thumbnailDisplayTransitionDuration' => 'int', 'thumbnailDisplayInterval' => 'int',
		'thumbnailLabelDisplay' => 'int', 'thumbnailLabelPosition' => 'word', 'thumbnailLabelAlignement' => 'word',
		'thumbnailLabelTitleMultiline' => 'int', 'thumbnailLabelDisplayDescription' => 'int',
		'thumbnailLabelDescriptionMultiline' => 'int', 'thumbnailAlignment' => 'word', 'gallerySorting' => 'word',
		'galleryMaxItems' => 'int', 'thumbnailGutterWidth' => 'int', 'thumbnailGutterHeight' => 'int',
		'thumbnailHoverEffect1' => 'word', 'thumbnailHoverEffect2' => 'word', 'thumbnailHoverEffect3' => 'word',
		'displayBreadcrumb' => 'int', 'breadcrumbAutoHideTopLevel' => 'int', 'breadcrumbOnlyCurrentLevel' => 'int',
		'galleryFilterTags' => 'word', 'thumbnailLevelUp' => 'int'
	);

	private $_folders = array();

    /**
     * Ouvre une galerie de l'instance. Passage obligé de tout écran ou opération qui
     * reçoit un identifiant.
     *
     * @param mixed $mixId identifiant reçu
     * @param int $id_module instance courante
     * @return nanogallery|null galerie, null si elle n'existe pas dans l'instance
     */
	static public function openGallery($mixId, $id_module) {
		if (empty($mixId) || !is_numeric($mixId)) return null;
		$objGallery = new self();
		return $objGallery->open($mixId) && $objGallery->fields['id_module'] == $id_module ? $objGallery : null;
	}

    /**
     * Ramène une valeur au type de son champ
     *
     * @param string $strType text, int, word (énumération, taille) ou color
     * @param mixed $mixValue valeur
     * @return mixed valeur, null si elle ne convient pas
     */
	static private function fieldvalue($strType, $mixValue) {
		if (!is_scalar($mixValue)) return null;
		$strValue = trim((string)$mixValue);
		switch ($strType) {
			case 'int': return $strValue === '' ? 0 : (is_numeric($strValue) ? (int)$strValue : null);
			case 'word': return preg_match('/^[A-Za-z0-9 _.-]*$/D', $strValue) ? $strValue : null;
			// #rgb(a), #rrggbb(aa), nom CSS, rgb(), rgba(), hsl(), hsla()… ou aucune
			case 'color': return preg_match('/^(#[0-9a-f]{3,8}|[a-z]+|(rgb|hsl|hsv)a?\([0-9a-z .,%\/]*\))?$/iD', $strValue) ? $strValue : null;
		}
		return (string)$mixValue;
	}

    /**
     * Affecte les champs d'un formulaire : seulement ceux de FIELDS, une valeur qui ne
     * convient pas laisse la précédente. Le dossier est un de ceux que l'arbre propose.
     *
     * @param array $arrValues valeurs postées
     * @param string $strPrefix préfixe des champs
     */
	public function setoptions($arrValues, $strPrefix) {
		// edit.php poste « nano_Description » : le nom de la colonne ne dépend pas de la casse
		$arrNames = array();
		foreach (array_keys(self::FIELDS) as $strField) $arrNames[strtolower($strPrefix.$strField)] = $strField;

		foreach ($arrValues as $strKey => $mixValue) {
			if (!isset($arrNames[strtolower((string)$strKey)])) continue;
			$strField = $arrNames[strtolower((string)$strKey)];
			$mixValue = self::fieldvalue(self::FIELDS[$strField], $mixValue);
			if (is_null($mixValue)) continue;
			if ($strField == 'id_folder' && $mixValue != 0 && $mixValue != ($this->fields['id_folder'] ?? 0) && !$this->isFolderVisible($mixValue)) continue;
			$this->fields[$strField] = $mixValue;
		}
	}

    /**
     * Un dossier dont la galerie peut montrer les images : un de ceux que propose l'arbre
     * (folders::getfolders), publics, publiés et dans un espace du module.
     *
     * @param int $idFolder dossier de la GED
     * @return boolean
     */
	private function isFolderVisible($idFolder) {
		if ((int)$idFolder <= 0) return false;
		$folders = $this->getfolders();
		return isset($folders['list'][(int)$idFolder]);
	}

    /**
     * Texte que nanogallery2 lit par .text() puis insère comme du HTML (allowHTMLinData) :
     * échappé deux fois, une pour chaque lecture.
     */
	private static function escapeTitle($strTitle) {
		return ploopi\str::htmlentities(htmlspecialchars((string)$strTitle, ENT_QUOTES, 'UTF-8'));
	}

    /**
     * Méthode statique qui
     * retourne la liste des galeries de l'instance du module
     *
     * @return array
     */
	static public function getGalleries($id_module) {
        $objQuery = new ploopi\query_select();
        $objQuery->add_select('ng.id, ng.id_user, ng.label, ng.description, fo.name, fo.nbelements');
        $objQuery->add_select("(SELECT count(*) FROM ploopi_mod_doc_file WHERE id_folder = fo.id AND LCASE(extension) IN ('jpg','jpeg','gif','png')) as nbmedias");
        $objQuery->add_from('ploopi_mod_nanogallery ng');
        $objQuery->add_leftjoin('ploopi_mod_doc_folder fo ON (fo.id = ng.id_folder)');
        $objQuery->add_where("ng.id_module = $id_module");
		return $objQuery->execute()->getarray();
	}

    /**
     * Constructeur
     */
	public function __construct() {	parent::__construct('ploopi_mod_nanogallery','id'); }

    /**
     * Charge l'objet depuis le sgbd
	 * Utilise avec les valeurs par défaut de la base de données sans argument
     */
	public function open(...$args) {
        if(sizeof($args) < 1 ) {
			$this->init_description();
			return true;
		} else {
			return parent::open($args);
		}
	}

    /**
     * L'utilisateur peut-il modifier cette galerie ? Avec l'action « Modifier », ou bien l'action
     * « Créer » s'il en est l'auteur. Une galerie neuve ne demande que l'action « Créer ».
     *
     * @return boolean
     */
	public function canEdit() {
		if ($this->new) return ploopi\acl::isactionallowed(self::ACTION_CREATE);
		if (ploopi\acl::isactionallowed(self::ACTION_MODIFY)) return true;

		return ploopi\acl::isactionallowed(self::ACTION_CREATE) && !empty($_SESSION['ploopi']['userid'])
			&& (int) $this->fields['id_user'] === (int) $_SESSION['ploopi']['userid'];
	}

    /**
     * Sauvegarde
     */
	public function save() {
		// Affecte automatiquement l'utilisateur, le workspace et le module, à la création :
		// une modification ne change pas l'auteur, dont dépend canEdit()
		if ($this->new) $this->setuwm();
		// Traitements spécifiques terminés, appel du parent
		return parent::save();
	}
	
    /**
     * Affiche la galerie
     */
	public function display() {
		// Ajout fichiers CSS et JS
		$template_body = self::template();
		$template_body->assign_block_vars('module_css', array('PATH' => './modules/nanogallery/include/css/nanogallery2.min.css'));
		$template_body->assign_block_vars('module_css', array('PATH' => './modules/nanogallery/include/css/nanogallery2.woff.min.css'));
		$template_body->assign_block_vars('module_js', array('PATH' => './modules/nanogallery/include/js/jquery.nanogallery2.min.js'));

		// Valeurs ramenées à leur type, y compris celles enregistrées avant ce contrôle
		$f = $this->fields;
		foreach (self::FIELDS as $strField => $strType) {
			$f[$strField] = self::fieldvalue($strType, $f[$strField] ?? '') ?? '';
		}
		// ID du DIV
		$divid = "nanogallery_".$f['id'];
		// Effets au survol
		$thumbnailHoverEffect2 = $f['thumbnailHoverEffect1'];
		if (!empty($f['thumbnailHoverEffect2'])) { $thumbnailHoverEffect2 .= '|'.$f['thumbnailHoverEffect2']; }
		if (!empty($f['thumbnailHoverEffect3'])) { $thumbnailHoverEffect2 .= '|'.$f['thumbnailHoverEffect3']; }
		// Gestion de la présentation
		$thumbnailWidth = $f['galleryLayout'] == 'justified' ? 'auto' : $f['thumbnailWidth'];
		$thumbnailHeight = $f['galleryLayout'] == 'cascading' ? 'auto' : $f['thumbnailHeight'];
		// Bordures du cadre
		$frameBorderHorizontal = empty($f['frameBorderHorizontal']) ? 0 : $f['frameBorderHorizontal'];
		$frameBorderVertical = empty($f['frameBorderVertical']) ? 0 : $f['frameBorderVertical'];
		// Styles du cadre
		$style = 'border-style: solid;';
		if (!empty($f['frameBorderColor'])) $style .= "border-color:{$f['frameBorderColor']};";
		$style .= "border-top-width:{$frameBorderHorizontal}px;border-bottom-width:{$frameBorderHorizontal}px;";
		$style .= "border-left-width:{$frameBorderVertical}px;border-right-width:{$frameBorderVertical}px;";
		if (!empty($f['frameBorderRadius'])) $style .= "border-radius:{$f['frameBorderRadius']}px;";
		if (!empty($f['frameBgColor'])) $style .= "background:{$f['frameBgColor']};";
		if (!empty($f['frameInternalVertical'])) $style .= "padding-left:{$f['frameInternalVertical']}px;padding-right:{$f['frameInternalVertical']}px;";
		if (!empty($f['frameInternalHorizontal'])) $style .= "padding-top:{$f['frameInternalHorizontal']}px;padding-bottom:{$f['frameInternalHorizontal']}px;";
		if (!empty($f['frameExternalVertical'])) $style .= "margin-left:{$f['frameExternalVertical']}px;margin-right:{$f['frameExternalVertical']}px;";
		if (!empty($f['frameExternalHorizontal'])) $style .= "margin-top:{$f['frameExternalHorizontal']}px;margin-bottom:{$f['frameExternalHorizontal']}px;";

		// Réglages lus par nanogallery2 : encodés en JSON puis échappés pour l'attribut
		$arrSettings = array(
			'thumbnailOpenImage' => $f['thumbnailOpenImage'],
			'thumbnailWidth' => $thumbnailWidth,
			'thumbnailHeight' => $thumbnailHeight,
			'thumbnailBorderVertical' => $f['thumbnailBorderVertical'],
			'thumbnailBorderHorizontal' => $f['thumbnailBorderHorizontal'],
			'colorScheme' => array(
				'thumbnail' => array(
					'background' => $f['thumbnailBgColor'],
					'borderColor' => $f['thumbnailBorderColor']
				)
			),
			'galleryDisplayMode' => $f['galleryDisplayMode'],
			'galleryMaxRows' => $f['galleryMaxRows'],
			'galleryDisplayMoreStep' => $f['galleryDisplayMoreStep'],
			'galleryLastRowFull' => $f['galleryLastRowFull'],
			'galleryPaginationMode' => $f['galleryPaginationMode'],
			'thumbnailDisplayTransition' => $f['thumbnailDisplayTransition'],
			'thumbnailDisplayTransitionDuration' => $f['thumbnailDisplayTransitionDuration'],
			'thumbnailDisplayInterval' => $f['thumbnailDisplayInterval'],
			'thumbnailLabel' => array(
				'display' => $f['thumbnailLabelDisplay'],
				'position' => $f['thumbnailLabelPosition'],
				'align' => $f['thumbnailLabelAlignement'],
				'titleMultiLine' => $f['thumbnailLabelTitleMultiline'],
				'displayDescription' => $f['thumbnailLabelDisplayDescription'],
				'descriptionMultiLine' => $f['thumbnailLabelDescriptionMultiline']
			),
			'thumbnailAlignment' => $f['thumbnailAlignment'],
			'galleryMaxItems' => $f['galleryMaxItems'],
			'gallerySorting' => $f['gallerySorting'],
			'thumbnailGutterWidth' => $f['thumbnailGutterWidth'],
			'thumbnailGutterHeight' => $f['thumbnailGutterHeight'],
			'thumbnailHoverEffect2' => $thumbnailHoverEffect2,
			'displayBreadcrumb' => $f['displayBreadcrumb'],
			'breadcrumbAutoHideTopLevel' => $f['breadcrumbAutoHideTopLevel'],
			'breadcrumbOnlyCurrentLevel' => $f['breadcrumbOnlyCurrentLevel'],
			'galleryFilterTags' => $f['galleryFilterTags'],
			'thumbnailLevelUp' => $f['thumbnailLevelUp'],
			'allowHTMLinData' => true
		);

		?>
			<div ID="<?php echo $divid; ?>" style="<?php echo ploopi\str::htmlentities($style); ?>" data-nanogallery2="<?php echo ploopi\str::htmlentities(json_encode($arrSettings)); ?>">

				<?php $this->getFolderContent($f['id_folder'],true); ?>
			</div>
		<?php
	}

    /**
     * Affiche le contenu de l'album (récursif s'il contient des albums)
     */
	private function getFolderContent($idFolder, $toplevel = false) {
		// Albums
		if ($this->fields['useAlbums']) {
			$albums = $this->getAlbums($idFolder);
			if (!empty($albums)) {
				foreach($albums as $album) {
					if (!is_null($album['thumbnailName']) || $this->fields['flatAlbums'] == false) {
						if (is_null($album['thumbnailName'])) $album['thumbnailName'] = "modules/nanogallery/img/Folder-Icon.jpg";
						$str = '<a href="" data-ngkind="album" data-ngthumb="'.ploopi\str::htmlentities($album['thumbnailName']).'"';
						if (!$toplevel && $this->fields['flatAlbums'] == false) $str .= ' data-ngalbumid="'.$album['ngalbumid'].'"';
						$str .= ' data-ngid="'.$album['id'].'">ALBUM "'.self::escapeTitle($album['name']).'"</a>';
						echo $str;
					}
					$this->getFolderContent($album['id']);
				}
			}
		}
		// Images
		$arrImages = $this->getImages($idFolder);
		$imgIdx = 1;
		foreach ($arrImages as $img) {
			$crtImgId = $idFolder.sprintf('%04s', $imgIdx++);
			$str = '<a href="'.ploopi\str::htmlentities($img['file']).'" data-ngthumb="'.ploopi\str::htmlentities($img['file']).'" data-ngid="'.$img['ngid'].'"';
			if (!$toplevel) $str .= ' data-ngalbumid="'.$img['ngalbumid'].'"';
			// nanogallery lit data-ngdesc comme du HTML : la description saisie y entre comme du texte
			$str .= ' data-ngdesc="'.ploopi\str::htmlentities(ploopi\str::htmlentities($img['description']).'<hr>'.$img['specs']).'">'.self::escapeTitle($img['title']).'</a>';
			echo $str;
		}		
	}

    /**
     * Gabarit de la page en cours : celui du backoffice (loader::get_template(), le
     * socle ne publie plus de variable globale) ou celui du frontoffice (webedit).
     */
	public static function template() {
		$objTemplate = ploopi\loader::get_template();
		if (!is_object($objTemplate)) { global $template_body; $objTemplate = $template_body; }
		return $objTemplate;
	}

    /**
     * Renvoie la liste de toutes les images de la galerie
     */
	public function getAllImages() {
		$idFolder = $this->fields['id_folder'];
		// Images
		$arrImages = $this->getImages($idFolder);
		// Albums
		if ($this->fields['useAlbums']) {
			$arrImages = $this->addAlbumImages($arrImages, $idFolder);
		}
		return $arrImages;
	}

    /**
     * Renvoie les identifiants (md5id) des images de la galerie, albums compris.
     * Version légère de getAllImages() : ni lecture EXIF ni titres.
     */
	public function getImageIds() {
		$arrFolders = [intval($this->fields['id_folder'])];
		if ($this->fields['useAlbums']) {
			$folders = $this->getfolders();
			for ($i = 0; $i < count($arrFolders); $i++) {
				if (!empty($folders['tree'][$arrFolders[$i]])) {
					foreach ($folders['tree'][$arrFolders[$i]] as $id) $arrFolders[] = intval($id);
				}
			}
		}
		$arrFolders = array_filter($arrFolders, array($this, 'isFolderVisible'));
		if (empty($arrFolders)) return [];
		$objQuery = new ploopi\query_select();
		$objQuery->add_select('md5id');
		$objQuery->add_from('ploopi_mod_doc_file');
		$objQuery->add_where('id_folder IN ('.implode(',', $arrFolders).')');
		$objQuery->add_where("LCASE(extension) IN ('jpg','jpeg','gif','png')");
		$objResponse = $objQuery->execute();
		$arrIds = [];
		while ($row = $objResponse->fetchrow()) $arrIds[] = $row['md5id'];
		return $arrIds;
	}

    /**
     * Rajoute les images des albums à la liste (récursif)
     */
	private function addAlbumImages($arrImages, $idFolder ) {
		$albums = $this->getAlbums($idFolder);
		if (!empty($albums)) {
			foreach($albums as $album) {
				$newImages = $this->getImages($album['id']);
				if (!empty($newImages)) {
					foreach($newImages as $img) {
						$arrImages[] = $img;
					}
				}
				$arrImages = $this->addAlbumImages($arrImages,$album['id']);
			}
		}
		return $arrImages;
	}

    /**
     * Renvoie la liste des images de la galerie
     */
	private function getImages($idFolder = null) {
		if (is_null($idFolder)) $idFolder = $this->fields['id_folder'];
		$imgIdx = 1;
		$arrImages = array();
		if (!$this->isFolderVisible($idFolder)) return $arrImages;
        $objQuery = new ploopi\query_select();
        $objQuery->add_select('id,md5id,name,version,size,lcase(extension) as extension');
        $objQuery->add_from('ploopi_mod_doc_file');
        $objQuery->add_where("id_folder = ".$idFolder);
        $objQuery->add_where("LCASE(extension) IN ('jpg','jpeg','gif','png')");
		$objResponse = $objQuery->execute();
		if(!$objResponse->numrows()) { return $arrImages; }
	    while ($image = $objResponse->fetchrow()) {
			// Infos depuis les tables 'doc'
			$row['ngid'] = $idFolder.sprintf('%04s', $imgIdx++);
			$row['ngalbumid'] = $idFolder;
			// nanogallery2 insère l'adresse telle quelle dans son HTML : nom de fichier encodé
			$row['file'] = "documents/".$image['md5id'].'/'.rawurlencode($image['name']);
			$row['name'] = $image['name'];
			$row['md5id'] = $image['md5id'];
			$row['version'] = $image['version'];
			$row['extension'] = $image['extension'];
			$size = intdiv( $image['size'], 1024);
			$row['size'] = $size >= 1000 ? number_format( $size / 1024 , 2, ",", " "). " Mo " : $size." Ko ";
			// Titre et description saisis ?
			$objImg = new img();
			if ($objImg->open($image['md5id'])) {
				$row['title'] = $objImg->fields['title'];
				$row['description'] = $objImg->fields['description'];
			} else {
				$row['title'] = substr($image['name'], 0, strlen($image['name']) - strlen($image['extension']) - 1);
				$row['description'] = '';
			}
			// Recherche spécifications
			include_once './modules/doc/class_docfile.php';
			$docfile = new \docfile();
			$docfile->openmd5($image['md5id']);
            $file = $docfile->getfilepath();
			$exif = exif_read_data($file,0,true);
			// Les métadonnées EXIF viennent du fichier déposé : échappées avant d'entrer dans le HTML
			$exif = is_array($exif) ? self::escapeExif($exif) : [];
			$specs = ($exif['COMPUTED']['Width'] ?? '').(empty($exif['COMPUTED']['Width']) ? '':'x').($exif['COMPUTED']['Height'] ?? '').'<br>';
			$detail = '';
			if (isset($exif['COMPUTED']['ApertureFNumber'])) $detail .= $exif['COMPUTED']['ApertureFNumber'].' - ';
			if (isset($exif['EXIF']['ExposureTime'])) $detail .= $exif['EXIF']['ExposureTime'].' - ';
			if (isset($exif['EXIF']['FocalLengthIn35mmFilm'])) $detail .= $exif['EXIF']['FocalLengthIn35mmFilm'].'mm - ';
			if (isset($exif['EXIF']['ISOSpeedRatings'])) $detail .= ' ISO '.$exif['EXIF']['ISOSpeedRatings'];
			$specs .= (empty($detail) ? '' : $detail.'<br>');
			if (isset($exif['EXIF']['DateTimeOriginal'])) $specs .= 'Prise de vue '.$exif['EXIF']['DateTimeOriginal'];
			if (isset($exif['IFD0']['Model'])) $specs .= '<br>'.$exif['IFD0']['Model'];
			$row['specs'] = $row['size'].$specs;
			$arrImages[] = $row;
		}
		return $arrImages;
	}

    /**
     * Échappe récursivement les valeurs EXIF pour l'affichage HTML
     */
	private static function escapeExif($arrExif) {
		foreach ($arrExif as $key => $value) {
			$arrExif[$key] = is_array($value) ? self::escapeExif($value) : ploopi\str::htmlentities((string)$value);
		}
		return $arrExif;
	}

    /**
     * Renvoie l'adresse de l'image de l'album
	 * La première image, sinon une image standard du module
     */
	private function getAlbumThumbnail($idFolder) {
        $objQuery = new ploopi\query_select();
        $objQuery->add_select('id,md5id,name,version,size,lcase(extension) as extension');
        $objQuery->add_from('ploopi_mod_doc_file');
        $objQuery->add_where("id_folder = ".$idFolder);
        $objQuery->add_where("LCASE(extension) IN ('jpg','jpeg','gif','png')");
	    $objQuery->add_limit("1");
		$objResponse = $objQuery->execute();
		$thumbnailName = null;
		if($objResponse->numrows() >= 1) { 
			$image = $objResponse->fetchrow();
			$thumbnailName = "documents/".$image['md5id'].'/'.rawurlencode($image['name']);
		}
	    return $thumbnailName;
	}

    /**
     * Renvoie les albums contenus dans le dossier en paramètre
     */
	private function getAlbums($idFolder) {
		$folders = $this->getfolders();
		$childs = [];
		$childsIds = $folders['tree'][$idFolder];
		foreach($childsIds as $id) {
			$childs[$id] = $folders['list'][$id];
			$childs[$id]['thumbnailName'] = $this->getAlbumThumbnail($id);	
			$childs[$id]['ngalbumid'] = $idFolder;
			$childs[$id]['id'] = $id;
		}
		return $childs;
	}

    /**
     * Charge et renvoie les données de l'arborescence de dossiers
     */
	private function getfolders() {
		if (empty($this->_folders)) 
			$this->_folders = ploopi\nanogallery\folders::getfolders($this->fields['id_module']);
		return $this->_folders;
	} 

}
