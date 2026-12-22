<?php
/**
 * NanoGallery : Affichage backoffice de la galerie
 *
 * @author JPP
 * @copyright DSIC-EST
 */

// Id obligatoire, d'une galerie de l'instance courante
$objGallery = ploopi\nanogallery\nanogallery::openGallery($_GET['id'] ?? null, $this->getModuleId());
if (!is_null($objGallery)) {
		// Onglets
		?><div class="ploopi_tabs"><?php
		if (ploopi\acl::isactionallowed(ploopi\nanogallery\nanogallery::ACTION_MODIFY)) {
		?><a href="<?php echo ploopi\crypt::urlencode("admin.php?entity=admin&action=edit&id={$_GET['id']}"); ?>">
			<img src="./modules/nanogallery/img/edit_alpha.png" 
				style="width:20px;height:18px;">Modifier la galerie</a>
		<?php
		}
		?><a href="<?php echo ploopi\crypt::urlencode("admin.php?entity=public&action=list"); ?>">
			<img src="./modules/nanogallery/img/angle_double-left_alpha.png" 
				style="width:20px;height:18px;">Retour à la liste des galeries</a>
		</div>
		<?php
		// Galerie
		echo ploopi\skin::get()->open_simplebloc('Affichage de la galerie "'.ploopi\str::htmlentities($objGallery->fields['label']).'"');
		$objGallery->display();
		echo ploopi\skin::get()->close_simplebloc();
} else {
	ploopi\output::redirect(ploopi\crypt::urlencode('admin.php?entity=error'));
}


