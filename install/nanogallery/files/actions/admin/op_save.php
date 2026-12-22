<?php
/**
 * Enregistre la galerie
 */
use ploopi\crypt;
use ploopi\nanogallery\nanogallery;

if (ploopi\acl::isactionallowed([nanogallery::ACTION_CREATE,nanogallery::ACTION_MODIFY])) {

    if (!empty($_GET['id'])) {
		$objGallery = nanogallery::openGallery($_GET['id'], $this->getModuleId());
		if (is_null($objGallery)) 
			ploopi\output::redirect(crypt::urlencode("admin.php?entity=error"));
	} else {
		$objGallery = new nanogallery();
		$objGallery->setuwm();
	}
	if (!$objGallery->canEdit()) ploopi\output::redirect(crypt::urlencode("admin.php?entity=forbidden"));
    $objGallery->setoptions($_POST, 'nano_');
    $objGallery->save();

	ploopi\user_action_log::record(nanogallery::ACTION_MODIFY, $objGallery->fields['id']);
    ploopi\output::redirect(crypt::urlencode("admin.php?entity=admin&action={$_GET['tab']}&id={$objGallery->fields['id']}"));
}

ploopi\output::redirect(crypt::urlencode("admin.php?entity=forbidden"));


