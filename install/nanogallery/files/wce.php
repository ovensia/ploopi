<?php
/**
 * NanoGallery : Objet WCE dans le front-office
 *
 * @author JPP
 * @copyright DSIC-EST
 */
use ploopi\nanogallery\nanogallery;

// La galerie doit être de l'instance que désigne l'objet de l'article
$objGallery = nanogallery::openGallery($obj['object_id'], $obj['module_id']);
if (!is_null($objGallery)) {
	$objGallery->display();
} else {
	echo "Galerie ".(int) $obj['object_id']." non trouvée.<br>";
}


