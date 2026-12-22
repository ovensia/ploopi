<?php
/**
 * Enregistre la catégorie
 */
use ploopi\crypt;
use ploopi\news2;

if (ploopi\acl::isactionallowed(news2\tools::ACTION_MANAGECAT)) {

    if (!empty($_GET['id'])) {
		$newscat = news2\tools::openCategory($_GET['id'], $this->getModuleId());
		if (is_null($newscat)) 
			ploopi\output::redirect(crypt::urlencode("admin.php?entity=error"));
    } else {
		$newscat = new news2\news2cat();
		$newscat->setuwm();
	}
    // Seuls les champs du formulaire : propriétaire et cloisonnement n'en viennent pas
    $newscat->setvalues(array_filter(array_intersect_key($_POST, array_flip(array('newscat_title', 'newscat_description'))), 'is_string'), 'newscat_');
	if (empty($newscat->fields['title'])) {
		echo "<script nonce=\"".ploopi\csp::nonce()."\">
		alert('La catégorie ne comporte pas de titre !');
		{document.location.href='".crypt::urlencode("admin.php?entity=error")."';}
		</script>"; 
		ploopi\system::kill();
	}
    $newscat->save();
	ploopi\user_action_log::record(news2\tools::ACTION_MANAGECAT, $newscat->fields['id']);
    ploopi\output::redirect(crypt::urlencode("admin.php?entity=admin&action=catmodify&id={$news->fields['id']}"));
}

ploopi\output::redirect(crypt::urlencode("admin.php?entity=error"));

