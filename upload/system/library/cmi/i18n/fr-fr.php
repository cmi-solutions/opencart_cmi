<?php
/**
 * Extension de paiement CMI pour OpenCart : textes communs à la boutique et à l'administration
 * (historique du paiement, commentaires de l'historique de commande, résultats des actions CMI).
 *
 * Inclus par les fichiers de langue de l'extension ; les « %nom% » sont remplacés par des valeurs.
 */

// États du paiement
$_['state_none'] = 'non commencé';
$_['state_initiated'] = 'en attente de paiement';
$_['state_failed'] = 'refusé';
$_['state_client_cancelled'] = 'annulé par le client';
$_['state_voided'] = 'annulé';
$_['state_pre_confirmation_required'] = 'pré-autorisé, à confirmer';
$_['state_confirmed'] = 'encaissé';
$_['state_refunded'] = 'remboursé';

// Mots
$_['text_na'] = 'n/d';
$_['text_captured'] = 'encaissé';
$_['text_settled'] = 'réglé';
$_['text_declined'] = 'refusé';
$_['text_an_approval'] = 'une autorisation';
$_['text_a_failure'] = 'un échec';

// Historique du paiement
$_['log_sent'] = 'Client envoyé vers la page de paiement CMI (OrderId %oid%, %amount% %currency%%order_amount%).';
$_['log_legacy_created'] = 'Paiement commencé avec la version 1.x de l\'extension (OrderId %oid%).';
$_['log_callback_captured'] = 'Callback CMI : paiement autorisé et encaissé (TransId : %transid%).';
$_['log_callback_preauthorized'] = 'Callback CMI : paiement pré-autorisé (TransId : %transid%). Confirmez-le (Confirmer dans les actions CMI) pour encaisser les fonds ; n\'expédiez pas avant.';
$_['log_callback_preauthorized_standard'] = 'Callback CMI : paiement pré-autorisé (TransId : %transid%). Confirmez-le dans le back-office CMI pour encaisser les fonds ; n\'expédiez pas avant.';
$_['log_callback_declined'] = 'Callback CMI : paiement refusé (%error%, ProcReturnCode %code%).';
$_['log_callback_ignored'] = 'Callback CMI ignoré : il indique %result% (ProcReturnCode %code%) mais le paiement est déjà %state%.';
$_['log_callback_wrong_currency'] = 'CMI a autorisé le paiement dans la devise %currency%, et non dans la devise envoyée (%sent%). Le paiement n\'a pas été accepté ; vérifiez-le dans le back-office CMI.';
$_['log_callback_wrong_amount'] = 'Le montant autorisé par CMI (%amount%) n\'est pas le montant envoyé (%sent%). Le paiement n\'a pas été accepté ; vérifiez-le dans le back-office CMI.';
$_['log_callback_after_cancel'] = 'CMI a autorisé un paiement pour cette commande après son annulation. Il n\'a pas été encaissé : annulez-le avec Annuler dans les actions CMI, ou dans le back-office CMI (TransId : %transid%).';
$_['log_callback_double_payment'] = 'CMI a autorisé un second paiement pour cette commande, déjà payée avec l\'OrderId %other%. Il n\'a pas été encaissé : annulez-le avec Annuler dans les actions CMI, ou dans le back-office CMI (TransId : %transid%).';
$_['log_return_declined'] = 'Paiement refusé sur la page CMI (%error%, ProcReturnCode %code%).';
$_['log_return_not_captured'] = 'Paiement autorisé sur CMI (TransId : %transid%), mais le callback de CMI n\'a pas atteint la boutique, donc CMI ne l\'a pas encaissé : il est seulement pré-autorisé. Confirmez-le (Confirmer dans les actions CMI) pour encaisser les fonds.';
$_['log_return_not_captured_standard'] = 'Paiement autorisé sur CMI (TransId : %transid%), mais le callback de CMI n\'a pas atteint la boutique, donc CMI ne l\'a pas encaissé : il est seulement pré-autorisé. Encaissez-le dans le back-office CMI.';
$_['log_confirmed'] = 'Pré-autorisation confirmée et encaissée sur CMI (TransId : %transid%).';
$_['log_voided'] = 'Pré-autorisation annulée sur CMI (TransId : %transid%).';
$_['log_refunded'] = 'Remboursement de %amount% %currency%%order_amount% effectué sur CMI (TransId : %transid%). Total remboursé : %refunded% sur %total% %currency%.%reason%';
$_['log_refund_reason'] = 'Motif : %reason%';
$_['log_check_not_found'] = 'Vérifier CMI : aucune transaction trouvée sur CMI pour cette commande (le client n\'a pas payé).';
$_['log_check_voided'] = 'Vérifier CMI : le paiement est annulé sur CMI (TransId : %transid%).';
$_['log_check_refunded'] = 'Vérifier CMI : le paiement est entièrement remboursé sur CMI (TransId : %transid%).';
$_['log_check_partly_refunded'] = 'Vérifier CMI : le paiement est partiellement remboursé sur CMI (%refunded% sur %total% %currency%).';
$_['log_check_preauthorized'] = 'Vérifier CMI : le paiement est pré-autorisé sur CMI (AuthCode : %authcode%, TransId : %transid%). Confirmez-le pour encaisser les fonds ; n\'expédiez pas avant.';
$_['log_check_captured'] = 'Vérifier CMI : le paiement est %label% sur CMI (AuthCode : %authcode%, TransId : %transid%). La commande peut être expédiée.';
$_['log_check_unknown_state'] = 'Vérifier CMI : CMI n\'a pas indiqué l\'état du paiement. Rien n\'a été modifié ; veuillez vérifier le back-office CMI.';
$_['log_check_declined'] = 'Vérifier CMI : le paiement a été refusé (ProcReturnCode : %code%, %error%).';
$_['log_check_pending_bank'] = 'Vérifier CMI : le paiement attend la confirmation de la banque (PN).';
$_['log_check_in_progress'] = 'Vérifier CMI : le paiement est en cours sur CMI (NW).';
$_['log_check_reversal'] = 'Vérifier CMI : CMI indique qu\'une annulation est nécessaire (R).';
$_['log_check_unexpected'] = 'Vérifier CMI : réponse inattendue de CMI (%answer%).';
$_['log_check_backoffice_refund'] = 'Vérifier CMI : un remboursement de %amount% %currency% effectué dans le back-office CMI a été enregistré.';
$_['log_capture_failed'] = 'CMI n\'a pas encaissé le paiement de l\'OrderId %oid% (il est toujours pré-autorisé sur CMI) : la commande repasse à « Pré-autorisé ». Confirmez-le ou annulez-le depuis les actions CMI.';
$_['log_auto_unreachable'] = 'Vérification automatique : CMI n\'a pas pu être joint (%error%).';
$_['log_customer_cancelled'] = 'Le client a cliqué sur Annuler sur la page de paiement CMI.';
$_['log_customer_cancel_refused'] = 'Le client a cliqué sur Annuler sur la page de paiement CMI, mais CMI indique un paiement pour cette commande, ou son état n\'a pas pu être vérifié (%status%). Rien n\'a été modifié.';

// Résultats des actions CMI
$_['msg_already_confirmed'] = 'Ce paiement est déjà confirmé.';
$_['msg_already_cancelled'] = 'Ce paiement est déjà annulé.';
$_['msg_not_preauthorized'] = 'Seul un paiement CMI pré-autorisé peut être confirmé.';
$_['msg_void_not_preauthorized'] = 'Seul un paiement CMI pré-autorisé peut être annulé. Un paiement confirmé doit être remboursé.';
$_['msg_refund_not_captured'] = 'Seul un paiement CMI confirmé peut être remboursé. Une pré-autorisation doit être annulée.';
$_['msg_refund_amount_unknown'] = 'Le montant débité par CMI n\'a pas été enregistré pour cette ancienne commande, le remboursement ne peut donc pas être calculé. Veuillez la rembourser depuis le back-office CMI.';
$_['msg_refund_invalid'] = 'Montant de remboursement invalide.';
$_['msg_refund_exceeded'] = 'Le remboursement (%amount% %currency%) dépasse le solde restant (%remaining% %currency%).';
$_['msg_refund_out_of_sync'] = 'CMI indique %cmi% %currency% déjà remboursés, mais seulement %recorded% %currency% sont enregistrés ici : un remboursement a probablement été fait dans le back-office CMI. Cliquez sur Vérifier CMI pour mettre la commande à jour, puis remboursez le solde restant.';
$_['msg_confirm_refused'] = 'CMI a refusé de confirmer le paiement.%error%';
$_['msg_void_refused'] = 'CMI a refusé d\'annuler le paiement.%error%';
$_['msg_refund_refused'] = 'CMI a refusé le remboursement.%error%';
$_['msg_api_not_configured'] = 'L\'API CMI n\'est pas configurée (Kit complet avec l\'URL, l\'identifiant et le mot de passe de l\'API).';
$_['msg_api_unreachable'] = 'L\'API CMI n\'a pas pu être jointe, rien n\'a été modifié : %error%';
$_['msg_check_failed'] = 'Impossible de vérifier le paiement auprès de CMI : %error%';
$_['msg_check_not_found'] = 'Aucune transaction trouvée sur CMI : le client n\'a pas payé.';
$_['msg_verification_failed'] = 'Impossible de vérifier le paiement auprès de CMI, rien n\'a donc été envoyé : %error%';
$_['msg_oid_not_found'] = 'L\'OrderId %oid% est introuvable dans le back-office CMI. Rien n\'a été envoyé à CMI.';
$_['msg_oid_unverified'] = 'La transaction CMI de l\'OrderId %oid% ne peut pas être rattachée à cette commande (aucune confirmation de paiement ni aucun montant enregistré). Rien n\'a été envoyé à CMI ; veuillez la gérer depuis le back-office CMI.';
$_['msg_oid_foreign'] = 'L\'OrderId %oid% existe dans le back-office CMI mais appartient à un autre paiement, pas à cette commande. Rien n\'a été envoyé à CMI.';
$_['msg_guard_not_preauthorized'] = 'CMI n\'indique aucune pré-autorisation active pour cette commande : elle ne peut être ni confirmée ni annulée.%updated%';
$_['msg_guard_already_captured'] = 'Ce paiement est déjà encaissé sur CMI. Remboursez-le plutôt.%updated%';
$_['msg_guard_not_captured'] = 'Ce paiement n\'est pas encaissé sur CMI, il ne peut donc pas être remboursé. Annulez plutôt la pré-autorisation.%updated%';
$_['msg_guard_voided'] = 'Ce paiement est déjà annulé sur CMI.%updated%';
$_['msg_guard_unknown_state'] = 'CMI n\'a pas indiqué l\'état du paiement, rien n\'a donc été envoyé. Veuillez vérifier la commande dans le back-office CMI.%updated%';
$_['msg_order_updated_to_match'] = 'La commande a été mise à jour selon CMI.';
$_['msg_in_progress'] = 'Une autre opération est en cours sur ce paiement. Veuillez réessayer dans un instant.';

// Export RGPD (OpenCart 4)
$_['gdpr_heading'] = 'Paiements par carte (CMI)';
$_['gdpr_intro'] = 'Les paiements par carte de vos commandes, tels qu\'enregistrés par la boutique. Seuls les 4 derniers chiffres de la carte sont conservés.';
$_['gdpr_order'] = 'Commande';
$_['gdpr_oid'] = 'OrderId CMI';
$_['gdpr_state'] = 'État';
$_['gdpr_amount'] = 'Montant débité';
$_['gdpr_amount_order'] = 'Montant de la commande';
$_['gdpr_refunded'] = 'Remboursé';
$_['gdpr_card'] = 'Carte';
$_['gdpr_date'] = 'Date';
