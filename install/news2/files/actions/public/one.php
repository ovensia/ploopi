<?php

/**
 * Affichage d'une news
 *
 */
use ploopi\str;
use ploopi\news2;

/**
 * On vérifie que l'identifiant de news est valide, et qu'il désigne une news de
 * l'instance courante, dans un espace visible. Une news non publiée n'est montrée qu'à
 * qui peut la modifier ou la publier, comme dans la liste (tools::getNews).
 */
$news = news2\tools::openNews($_GET['id'] ?? null, $this->getModuleId());
$booNewsVisible = !is_null($news)
    && ($news->fields['published'] || ploopi\acl::isactionallowed([news2\tools::ACTION_MODIFY, news2\tools::ACTION_PUBLISH]));

if ($booNewsVisible) {
	// Incrémente le nombre de clicks pour la news
    if (ploopi\session::setflag('news_nbclick',$_GET['id'])) {
        $news->fields['nbclick']++;
        $news->save();
    }

    echo ploopi\skin::get()->open_simplebloc(str::htmlentities($news->fields['title']));

    $localdate = ploopi\date::timestamp2local($news->fields['date_publish']);
    $source = ($news->fields['source']=='') ? 'Inconnue' : $news->fields['source'];
    $newscat = new news2\news2cat();
    $cat = ($newscat->open($news->fields['id_cat'])) ? $newscat->fields['title'] : 'Inconnue';

    ?>
    <div class="news">
		<table style="width:100%;<?php if ($news->fields['hot']) echo 'border:2px solid red;'; ?>">
			<tr>
				<td style="width:35%;"><?php if (news2\tools::url($news->fields['background']) != '') { ?><img src="./<?php echo news2\tools::url($news->fields['background']); ?>" alt=""
					style="display:block;max-width:90%;margin:0 auto;"/><?php } ?>
				</td>
				<td>
					<div><b>Publié le</b> <?php echo str::htmlentities($localdate['date']); ?> 
						à <?php echo str::htmlentities($localdate['time']); ?>
						<?php
							$user = new ploopi\user();
							if ($user->open($news->fields['id_user'])) 
								echo str::htmlentities(" par {$user->fields['firstname']} {$user->fields['lastname']}");
						?>
					</div>
					<div><b><?php echo 'Catégorie' ?></b>:&nbsp;<?php echo str::htmlentities($cat); ?></div>
					<div><b><?php echo 'Source'; ?></b>:&nbsp;<?php echo str::htmlentities($source); ?></div>
					<?php
					if ($news->fields['url']!='') {
						if ($news->fields['urltitle'] == '') {$urltitle = 'Lien';} else {$urltitle = $news->fields['urltitle'];}
						?>
						    <div><b><?php echo 'Lien'; ?></b>:&nbsp;
								<a target="_blank" href="<?php echo news2\tools::url($news->fields['url']); ?>">
									<?php echo str::htmlentities($urltitle); ?>
								</a>
							</div>
						<?php
					}
					?>
					<div><b><?php echo 'Lectures'; ?></b>:&nbsp;<?php echo $news->fields['nbclick']; ?></div>
					<div><?php echo news2\tools::content($news->fields['content']); ?></div>
				</td>
			</tr>
		</table>
    </div>
    <div class="news2_separation">
        <?php ploopi\annotation::display(news2\tools::OBJECT_NEWS2, $news->fields['id'], $news->fields['title']); ?>
    </div>
    <?php

    echo ploopi\skin::get()->close_simplebloc();
}


