<?php
// Textes communs avec l'administration (historique du paiement, commentaires de commande)
include DIR_EXTENSION . 'cmi/system/library/cmi/i18n/fr-fr.php';

// Paiement
$_['text_title'] = 'Carte bancaire (CMI)';
$_['text_secure'] = 'Vous serez redirigé vers la page de paiement sécurisée de CMI pour payer par carte (Visa, Mastercard, Maestro, CMI).';
$_['text_testmode'] = 'Mode test : les paiements vont sur la plateforme de test de CMI et aucune carte n\'est débitée.';
$_['text_redirecting'] = 'Redirection vers la page de paiement sécurisée de CMI…';
$_['button_confirm'] = 'Confirmer la commande';
$_['error_session'] = 'Votre session a expiré. Veuillez recommencer la commande.';
$_['error_unavailable'] = 'Ce moyen de paiement n\'est pas disponible.';
$_['error_generic'] = 'Le paiement n\'a pas pu être lancé. Veuillez réessayer.';
$_['error_name'] = 'Pour payer par carte avec CMI, veuillez saisir vos nom et prénom en lettres latines dans votre adresse de paiement (par exemple : Mohamed Alami).';
$_['error_currency'] = 'Le paiement par carte en %s est momentanément indisponible. Veuillez choisir une autre devise ou contacter la boutique.';

// Page de résultat
$_['text_home'] = 'Accueil';
$_['text_order_reference'] = 'Commande n° %s';
$_['text_contact'] = 'Pour toute question, contactez-nous.';
$_['button_retry'] = 'Réessayer';
$_['button_refresh'] = 'Actualiser';
$_['button_continue'] = 'Continuer mes achats';
$_['result_title_declined'] = 'Paiement refusé';
$_['result_text_declined'] = 'Votre paiement a été refusé par la banque : votre commande n\'a pas été passée et rien n\'a été débité. Vous pouvez réessayer, avec la même carte ou une autre.';
$_['result_title_cancelled'] = 'Paiement annulé';
$_['result_text_cancelled'] = 'Vous avez annulé le paiement : votre commande n\'a pas été passée. Votre panier est conservé, vous pouvez réessayer quand vous le souhaitez.';
$_['result_title_confirming'] = 'Paiement en cours de confirmation';
$_['result_text_confirming'] = 'CMI a accepté votre paiement et nous le confirmons. Cette page s\'actualise dans quelques secondes ; veuillez ne pas payer une seconde fois.';
$_['result_title_pending'] = 'Paiement pas encore reçu';
$_['result_text_pending'] = 'Nous n\'avons pas encore reçu le résultat de votre paiement. Si vous avez payé, votre commande sera confirmée sous peu et vous recevrez un e-mail ; veuillez ne pas payer une seconde fois. Si vous n\'avez pas payé, vous pouvez réessayer.';
$_['result_title_closed'] = 'Paiement annulé';
$_['result_text_closed'] = 'Le paiement de cette commande a été annulé ou remboursé.';
$_['result_title_unreadable'] = 'Résultat du paiement indisponible';
$_['result_text_unreadable'] = 'Le résultat de votre paiement n\'a pas pu être lu. Si vous avez payé, votre commande sera mise à jour sous peu et vous recevrez un e-mail ; sinon, veuillez nous contacter.';
