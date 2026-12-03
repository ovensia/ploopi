-- Extraction du texte des documents XML : le script livré est bin/xml2txt.sh
UPDATE `ploopi_mod_doc_parser` SET `path` = 'bin/xml2txt.sh %f' WHERE `path` = 'bin/xml2txt %f';
