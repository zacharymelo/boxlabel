<?php
/* Copyright (C) 2026 DPG Supply */

/**
 * \file    productlot_print.php
 * \ingroup boxlabel
 * \brief   Print (reprint) the box label of a lot/serial, from the Lot/Serial card.
 *
 * Finds the latest box label for the lot, regenerates its PDF and streams it inline
 * for printing. If the lot has no label yet and the user may create labels, one is
 * created from the lot (MO, batch, product and manufacturing date filled automatically).
 */

$res = 0;
if (!$res && file_exists("../main.inc.php")) { $res = @include "../main.inc.php"; }
if (!$res && file_exists("../../main.inc.php")) { $res = @include "../../main.inc.php"; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include "../../../main.inc.php"; }
if (!$res) { die("Include of main fails"); }
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/productlot.class.php';
dol_include_once('/boxlabel/class/boxlabel.class.php');

$langs->loadLangs(array('boxlabel@boxlabel', 'products', 'productbatch'));

$id = GETPOSTINT('id');

// Access control
restrictedArea($user, 'boxlabel', 0, '', 'boxlabel');
if (!$user->hasRight('produit', 'lire')) {
	accessforbidden();
}

$permwrite = $user->hasRight('boxlabel', 'boxlabel', 'write');

$lot = new Productlot($db);
if ($id <= 0 || $lot->fetch($id) <= 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

$backurl = DOL_URL_ROOT.'/product/stock/productlot_card.php?id='.((int) $lot->id);

$label = new BoxLabel($db);
$label_id = $label->findIdForLot($lot->id, $lot->fk_product, $lot->batch);

if ($label_id < 0) {
	setEventMessages($label->error, $label->errors, 'errors');
	header('Location: '.$backurl);
	exit;
}

if ($label_id == 0) {
	if (!$permwrite) {
		setEventMessages($langs->trans('NoBoxLabelForLot'), null, 'errors');
		header('Location: '.$backurl);
		exit;
	}
	$label_id = $label->createFromLot($lot, $user);
	if ($label_id <= 0) {
		setEventMessages($label->error, $label->errors, 'errors');
		header('Location: '.$backurl);
		exit;
	}
}

if ($label->fetch($label_id) <= 0) {
	setEventMessages($label->error, $label->errors, 'errors');
	header('Location: '.$backurl);
	exit;
}

// Regenerate so the reprint reflects the current template/header settings
if ($label->buildLabelPdf($langs) <= 0) {
	setEventMessages($label->error, $label->errors, 'errors');
	header('Location: '.$backurl);
	exit;
}
if ($label->status == BoxLabel::STATUS_DRAFT) {
	$label->validate($user);
}

$dir = $conf->boxlabel->dir_output;
if (!empty($conf->boxlabel->multidir_output[$label->entity])) {
	$dir = $conf->boxlabel->multidir_output[$label->entity];
}
$filepath = $dir.'/'.$label->last_main_doc;

if (empty($label->last_main_doc) || !file_exists($filepath)) {
	setEventMessages($langs->trans('BoxLabelPdfNotFound'), null, 'errors');
	header('Location: '.$backurl);
	exit;
}

// Stream inline so the browser opens it ready to print
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="'.basename($filepath).'"');
header('Content-Length: '.filesize($filepath));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($filepath);

$db->close();
exit;
