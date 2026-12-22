<?php
/**
 * Enregistre la news
 */
use ploopi\crypt;
use ploopi\news2;
use ploopi\news2\tools;

// « Rédiger » crée une news, « Modifier » est exigé pour une news existante
if (ploopi\acl::isactionallowed(empty($_GET['id']) ? tools::ACTION_WRITE : tools::ACTION_MODIFY)) {

    if (!empty($_GET['id'])) {
    	if (!is_numeric($_GET['id'])) {
			ploopi\output::redirect(crypt::urlencode("admin.php?entity=error"));
		}
		// L'identifiant doit désigner une news de l'instance courante, dans un espace visible
		$news = tools::openNews($_GET['id'], $this->getModuleId());
		if (is_null($news)) {
			ploopi\output::redirect(crypt::urlencode("admin.php?entity=admin"));
		}
    } else {
		$news = new news2\news2();
		$news->init_description();
		$news->setuwm();
	}
	
    // Seuls les champs du formulaire : ni propriétaire, ni cloisonnement, ni publication (op_publish)
    $news->setvalues(array_filter(array_intersect_key($_POST, array_flip(array(
		'news_title', 'news_id_cat', 'news_source', 'news_hot', 'news_urltitle', 'news_url', 'news_background'
	))), 'is_string'), 'news_');
	// La catégorie est une de celles de l'instance, ou aucune
	if (isset($_POST['news_id_cat']) && is_null(tools::openCategory($news->fields['id_cat'], $this->getModuleId()))) {
		$news->fields['id_cat'] = 0;
	}
	if (empty($news->fields['title'])) {
		echo "<script nonce=\"".ploopi\csp::nonce()."\">
		alert('La nouvelle ne comporte pas de titre !');
		{document.location.href='".crypt::urlencode("admin.php?entity=error")."';}
		</script>"; 
		ploopi\system::kill();
	}

    if (isset($_POST['fck_news_content'])) {
		$news->fields['content'] = $_POST['fck_news_content'];
	}
    if (isset($_POST['news_date_publish'])) 
		$news->fields['date_publish'] = 
			ploopi\date::local2timestamp(
				$_POST['news_date_publish'], 
				$_POST['newsx_time_publish'], 
				_PLOOPI_DATEFORMAT_US
			);
    $news->save();

    if ($news->new) 
		ploopi\user_action_log::record(tools::ACTION_WRITE, $news->fields['id']);
    else 
		ploopi\user_action_log::record(tools::ACTION_MODIFY, $news->fields['id']);
    ploopi\output::redirect(crypt::urlencode("admin.php?entity=admin&action=default&id={$news->fields['id']}"));
}

ploopi\output::redirect(crypt::urlencode("admin.php?entity=error"));

