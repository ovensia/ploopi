<?php
use ploopi\form_field;
use ploopi\form_button;
use ploopi\str;
use ploopi\news2;

// News visée : de l'instance courante et dans un espace visible, sinon saisie d'une nouvelle
$news = news2\tools::openNews($_GET['id'] ?? null, $this->getModuleId());

// Autorisation : « Rédiger » crée une news, « Modifier » est exigé pour une news existante
if (!ploopi\acl::isactionallowed(is_null($news) ? news2\tools::ACTION_WRITE : news2\tools::ACTION_MODIFY)) {
    ploopi\output::redirect(ploopi\crypt::urlencode('admin.php?entity=forbidden'));
}

$arrCateg = news2\tools::getCategoriesArray($this->getModuleid());
$arrHot = [ 0 => _PLOOPI_NO, 1 => _PLOOPI_YES];

// Affichage du titre en fonction du type d'opération (ajout/modif)
if (!is_null($news)) {
    echo ploopi\skin::get()->open_simplebloc(ploopi\str::htmlentities(str_replace("LABEL",$news->fields['title'],'Modifier la news \'LABEL\'')));
} else {
    echo ploopi\skin::get()->open_simplebloc('Rédiger une News');
    $news = new news2\news2();
    $news->init_description();
}
$localdate = (!empty($news->fields['date_publish']))
            ? ploopi\date::timestamp2local($news->fields['date_publish'],_PLOOPI_DATEFORMAT_US)
            : array('date' => ploopi\date::getdate(_PLOOPI_DATEFORMAT_US), 'time' => ploopi\date::gettime());

// Formulaire
$strUrl = "admin-light.php?entity=admin&action=op_write";
if (!empty($news->fields['id'])) $strUrl .= "&id=".$news->fields['id'];
$arrFormOptions = array('class' => 'ploopi_generate_form news2form');
$objForm = new ploopi\form('news2_form', ploopi\crypt::urlencode($strUrl), 'post', $arrFormOptions);

// Panneau 1
$objForm->addPanel($objPanel = new ploopi\form_panel('', null, ['style' => 'width:49%;float:left;clear:none;border:none;']));
$objPanel->addField(new form_field('input:text', 'Titre :', $news->fields['title'], 
	"news_title", "news_title", ['title' => "Titre de la nouvelle", 'required' => true]));
$objPanel->addField(new ploopi\form_select('Catégorie :', $arrCateg, $news->fields['id_cat'], 
	"news_id_cat", "news_id_cat", ['title' => "Catégorie à laquelle appartient la nouvelle"]));
$objPanel->addField(new form_field('input:text', 'Source :', $news->fields['source'],
    "news_source", "news_source", ['title' => "Source d'où est tirée l'information"]));
$objPanel->addField(new ploopi\form_select('A la Une :', $arrHot, $news->fields['hot'],
    "news_hot", "news_hot", ['style' => "width:60px;"]));

// Panneau 2
$objForm->addPanel($objPanel = new ploopi\form_panel('', null, ['style' => 'width:49%;float:left;clear:none;border:none;']));
$objPanel->addField(new form_field('input:date', 'Date de Publication', str::htmlentities($localdate['date']),
    "news_date_publish", "news_date_publish", ['title' => "Date de Publication", 'style' => 'width:100px;']));
$objPanel->addField(new form_field('input:text', 'Heure de Publication', str::htmlentities($localdate['time']),
    "newsx_time_publish", "newsx_time_publish", ['title' => "Heure de Publication", 'style' => 'width:100px;']));
$objPanel->addField(new form_field('input:text', 'Titre du Lien :', $news->fields['urltitle'],
    "news_urltitle", "news_urltitle", ['title' => "Texte affiché pour le lien"]));
news2\tools::addLink($objPanel, 'url', $news->fields['url'], 'Lien interne ou externe', 'news_');
news2\tools::addImg($objPanel, 'background', str::htmlentities($news->fields['background']), 'Image de fond', 'news_');

// Panneau 3 - Éditeur (TinyMCE, js/editor.js) : choix d'un fichier ou d'une image de la
// GED, insertion d'un objet ; le champ se transforme seul (data-ploopi-editor)
$objForm->addPanel($objPanel = new ploopi\form_panel('',null,['style' => 'width:100%;border:none;']));
$objPanel->addField(new ploopi\form_html('<textarea style="clear:both;width:95%;padding:0 5px;margin:0 5px;"
    name="fck_news_content" id="editor" data-ploopi-editor="complet" data-ploopi-editor-objects="1"'
    .' data-ploopi-editor-link="'.str::htmlentities(_PLOOPI_BASEPATH.'/admin-light.php?'.ploopi\crypt::queryencode('ploopi_op=doc_selectfile')).'"'
    .' data-ploopi-editor-image="'.str::htmlentities(_PLOOPI_BASEPATH.'/admin-light.php?'.ploopi\crypt::queryencode('ploopi_op=doc_selectimage')).'">'
    .str::htmlentities($news->fields['content']).'</textarea>'));

// Boutons
$objForm->addButton( new form_button('input:button', 'Annuler', null, null,
    ['style' => 'margin-left:4px;',
        'dataset' => ['ploopi-href' => ploopi\crypt::urlencode("admin.php?entity=admin&action=default")]]
));
$objForm->addButton( new form_button('input:reset', 'Réinitialiser', null, null, ['style' => 'margin-left:4px;']));
$objForm->addButton( new form_button('input:submit', 'Enregistrer', null, null, ['style' => 'margin-left:4px;']));

// Rendu
echo $objForm->render();
echo ploopi\skin::get()->close_simplebloc();
