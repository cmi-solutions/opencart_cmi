<?php
// Textes partagés avec la boutique (historique du paiement, commentaires, résultats des actions)
include DIR_EXTENSION . 'cmi/system/library/cmi/i18n/fr-fr.php';

// Titre
$_['heading_title'] = 'CMI';

// Liste des extensions
$_['text_cmi'] = '<a href="https://www.cmi.co.ma" target="_blank" rel="noopener"><img src="view/image/payment/cmi.png" alt="CMI" title="CMI" style="border: 1px solid #EEEEEE;" /></a>';
$_['text_extension'] = 'Extensions';
$_['text_success'] = 'Les réglages CMI sont enregistrés.';
$_['text_edit'] = 'Modifier CMI';

// Onglets
$_['tab_general'] = 'Général';
$_['tab_connection'] = 'Connexion CMI';
$_['tab_payment'] = 'Paiement';
$_['tab_statuses'] = 'Statuts de commande';
$_['tab_currencies'] = 'Devises';
$_['tab_advanced'] = 'Avancé';

// Champs
$_['entry_status'] = 'Statut';
$_['entry_title'] = 'Titre au paiement';
$_['entry_environment'] = 'Environnement';
$_['entry_merchant_id'] = 'Client ID (identifiant marchand)';
$_['entry_secret'] = 'Clé de hachage (store key)';
$_['entry_gateway'] = 'URL de la page de paiement';
$_['entry_kit'] = 'Kit CMI';
$_['entry_apigateway'] = 'URL de l\'API';
$_['entry_usernameapi'] = 'Utilisateur API';
$_['entry_passwordapi'] = 'Mot de passe API';
$_['entry_modeconfirm'] = 'Confirmation des paiements';
$_['entry_autoredirect'] = 'Retour automatique à la boutique';
$_['entry_language'] = 'Langue de la page de paiement CMI';
$_['entry_prefix'] = 'Préfixe des OrderId';
$_['entry_order_status'] = 'Paiement capturé';
$_['entry_preauth_status'] = 'Paiement pré-autorisé';
$_['entry_void_status'] = 'Pré-autorisation annulée';
$_['entry_refund_status'] = 'Paiement entièrement remboursé';
$_['entry_total'] = 'Total minimum de commande';
$_['entry_geo_zone'] = 'Zone géographique';
$_['entry_sort_order'] = 'Ordre de tri';
$_['entry_delete_data'] = 'Supprimer les données CMI à la désinstallation';
$_['entry_callback_url'] = 'URL de callback';
$_['entry_cron_url'] = 'Vérifications automatiques (cron)';

// Aide
$_['help_title'] = 'Nom du moyen de paiement affiché aux clients. Laisser vide pour « Carte bancaire (CMI) ».';
$_['help_environment'] = 'Test : plateforme de test CMI, aucune carte n\'est débitée. Production : paiements réels.';
$_['help_merchant_id'] = 'Le Client ID fourni par CMI.';
$_['help_secret'] = 'La clé de hachage définie dans le back-office CMI. Elle n\'est jamais affichée : laisser vide pour garder la clé enregistrée.';
$_['help_gateway'] = 'Laisser vide pour utiliser l\'adresse CMI de l\'environnement choisi.';
$_['help_kit'] = 'Kit Standard : les paiements se gèrent dans le back-office CMI. Kit Complet : Confirmer, Annuler, Rembourser et Vérifier CMI depuis OpenCart, et vérifications automatiques, avec l\'accès API fourni par CMI.';
$_['help_api'] = 'Kit Complet uniquement. Laisser l\'URL vide pour utiliser l\'adresse API CMI de l\'environnement choisi. Le mot de passe n\'est jamais affiché : laisser vide pour garder celui enregistré.';
$_['help_modeconfirm'] = 'Automatique : CMI capture le paiement tout de suite. Manuelle : le paiement est seulement pré-autorisé, et vous le capturez avec Confirmer (Kit Complet) ou dans le back-office CMI, par exemple quand la marchandise est disponible.';
$_['help_autoredirect'] = 'Ramener le client à la boutique dès le paiement terminé, sans clic sur la page CMI.';
$_['help_prefix'] = 'Placé avant le numéro de commande dans l\'OrderId envoyé à CMI (par exemple OC7F3A-125), pour que chaque site utilisant le même compte CMI ait ses propres OrderId. Lettres, chiffres, - et _ uniquement.';
$_['help_order_status'] = 'Statut d\'une commande dont le paiement est capturé.';
$_['help_preauth_status'] = 'Statut d\'une commande dont le paiement est pré-autorisé et attend d\'être confirmé. Ne pas choisir un statut des listes « en traitement » ou « terminée » de la boutique : OpenCart prendrait le stock avant la capture.';
$_['help_void_status'] = 'Statut d\'une commande dont la pré-autorisation est annulée.';
$_['help_refund_status'] = 'Statut d\'une commande entièrement remboursée. Un remboursement partiel garde le statut.';
$_['help_total'] = 'Total que la commande doit atteindre pour que CMI soit proposé. Laisser vide pour aucun minimum.';
$_['help_delete_data'] = 'À la désinstallation de l\'extension, supprimer aussi les enregistrements de paiement CMI et le statut « Pré-autorisé (CMI) ». Laisser décoché pour les garder pour une réinstallation ou une mise à jour.';
$_['help_callback_url'] = 'Envoyée avec chaque paiement ; rien à régler dans le back-office CMI. La boutique doit être joignable par CMI à cette adresse.';
$_['help_cron_url'] = 'Kit Complet : vérifie auprès de CMI les paiements encore en attente (15 min, 1 h et 6 h après le départ du client vers CMI) et que les captures automatiques ont été faites. Les vérifications se font aussi à l\'ouverture de la liste des commandes ; pour des vérifications régulières, appeler cette adresse toutes les 10 minutes, par exemple avec :';
$_['help_rates'] = 'CMI débite en dirhams marocains (MAD). Une commande dans une autre devise est convertie avec les taux de change d\'OpenCart (Système > Localisation > Devises ; MAD doit y exister, elle peut rester désactivée). Pour utiliser un autre taux pour une devise, saisir la valeur de 1 MAD dans cette devise ; laisser vide pour le taux d\'OpenCart.';
$_['help_rates_example'] = 'Exemple : 1 MAD = 0,092 EUR, saisir 0.092 pour EUR.';

// Choix
$_['text_env_test'] = 'Test';
$_['text_env_production'] = 'Production';
$_['text_kit_standard'] = 'Kit Standard';
$_['text_kit_complete'] = 'Kit Complet';
$_['text_automatic'] = 'Automatique';
$_['text_manual'] = 'Manuelle';
$_['text_language_auto'] = 'Langue de la boutique';
$_['text_language_fr'] = 'Français';
$_['text_language_en'] = 'Anglais';
$_['text_language_ar'] = 'Arabe';
$_['text_keep_status'] = '--- Garder le statut ---';
$_['text_secret_saved'] = 'Enregistrée (laisser vide pour la garder)';
$_['text_show'] = 'Afficher';
$_['text_no_rate'] = 'aucun taux';
$_['text_currency_disabled'] = 'désactivée';
$_['text_no_currencies'] = 'La boutique n\'a pas d\'autre devise que MAD.';
$_['text_mad_missing'] = 'La devise MAD (dirham marocain) n\'existe pas dans Système > Localisation > Devises. Ajoutez-la (elle peut rester désactivée) ou saisissez un taux ci-dessous pour chaque devise, sinon CMI n\'est pas proposé.';
$_['text_test_warning'] = 'Mode test : les paiements vont sur la plateforme de test CMI.';

// Colonnes
$_['column_currency'] = 'Devise';
$_['column_rate'] = 'Valeur de 1 MAD';
$_['column_opencart_rate'] = 'Taux OpenCart';
$_['column_cmi'] = 'CMI';
$_['column_date'] = 'Date';
$_['column_message'] = 'Message';

// Onglet de la commande
$_['text_no_transaction'] = 'Aucun paiement CMI n\'est enregistré pour cette commande.';
$_['text_oid'] = 'OrderId CMI';
$_['text_state'] = 'Paiement';
$_['text_amount'] = 'Montant débité';
$_['text_refunded'] = 'Remboursé';
$_['text_remaining'] = 'Restant';
$_['text_rate'] = 'Taux';
$_['text_card'] = 'Carte';
$_['text_transid'] = 'TransId';
$_['text_authcode'] = 'AuthCode';
$_['text_cmi_state'] = 'État chez CMI';
$_['text_preauth_date'] = 'Pré-autorisé le';
$_['text_kit'] = 'Kit';
$_['text_environment'] = 'Environnement';
$_['text_attempts'] = 'Tentatives de paiement';
$_['text_history'] = 'Historique du paiement CMI';
$_['text_standard_note'] = 'Kit Standard : confirmer, annuler et rembourser ce paiement dans le back-office CMI.';
$_['text_api_missing'] = 'Kit Complet : saisir l\'utilisateur et le mot de passe API dans les réglages CMI pour utiliser les actions CMI.';
$_['text_legacy'] = 'Payé avec la version 1.x de l\'extension : le montant débité n\'a pas été enregistré.';
$_['text_legacy_short'] = 'version 1.x';
$_['text_capture_check'] = 'La capture par CMI sera vérifiée automatiquement dans quelques minutes.';
$_['text_partly_refunded'] = 'remboursé en partie';
$_['text_preauth_warning'] = 'Ce paiement a été pré-autorisé il y a %s jours. Une pré-autorisation ne dure qu\'un temps limité (en général 7 jours, fixé par la banque de la carte) : au-delà, la capture peut être refusée. Confirmer quand même ?';
$_['text_confirm_confirm'] = 'Capturer ce paiement chez CMI ?';
$_['text_confirm_void'] = 'Annuler cette pré-autorisation chez CMI ? Le client ne sera pas débité. C\'est définitif.';
$_['text_confirm_refund'] = 'Rembourser ce montant sur la carte du client chez CMI ? C\'est définitif.';
$_['text_refund_title'] = 'Remboursement CMI';
$_['text_working'] = 'Veuillez patienter…';
$_['entry_refund_amount'] = 'Montant';
$_['entry_refund_reason'] = 'Motif (facultatif)';
$_['help_refund_amount'] = 'Laisser vide pour rembourser le solde restant.';

// Boutons
$_['button_confirm'] = 'Confirmer';
$_['button_void'] = 'Annuler';
$_['button_refund'] = 'Rembourser';
$_['button_check'] = 'Vérifier CMI';
$_['button_close'] = 'Fermer';

// Erreurs
$_['error_permission'] = 'Attention : vous n\'avez pas la permission de modifier le paiement CMI !';
$_['error_form'] = 'Attention : veuillez corriger les erreurs du formulaire.';
$_['error_required'] = 'Obligatoire.';
$_['error_secret_sks'] = 'La clé de hachage ne doit pas contenir « SKS ». Définissez une autre clé dans le back-office CMI et saisissez-la ici.';
$_['error_https'] = 'L\'adresse doit commencer par https://.';
$_['error_cmi_host'] = 'Seules les adresses de CMI (sur cmi.co.ma) sont acceptées. Pour une autre adresse donnée par CMI, ajoutez son hôte à CMI_EXTRA_HOSTS dans les fichiers config.php d\'OpenCart (voir le README).';
$_['error_api_url_gateway'] = 'C\'est l\'adresse de la page de paiement, pas celle de l\'API (qui se termine par /fim/api).';
$_['error_prefix'] = 'Lettres, chiffres, - et _ uniquement, 20 caractères au plus.';
$_['error_same_status'] = 'Choisir un autre statut que celui de « Paiement capturé ».';
$_['error_rate'] = 'Taux invalide pour %s.';
$_['error_no_transaction'] = 'Aucun paiement CMI trouvé pour cette commande.';
$_['error_action'] = 'Action inconnue.';
$_['error_request'] = 'La requête a échoué. Rechargez la page et réessayez.';
$_['warning_direct_status'] = 'La boutique n\'a pas pu joindre sa partie publique : le statut a été changé sans les étapes de la boutique d\'OpenCart (stock, e-mails). Vérifiez l\'adresse de la boutique dans config.php ; le détail est dans le journal cmi.log.';

// OpenCart 4
$_['help_cron_url_oc4'] = 'Kit complet : vérifie auprès du CMI les paiements encore en attente (15 min, 1 h et 6 h après le départ du client vers le CMI) et que les captures automatiques ont bien été faites. Les vérifications sont faites à l\'ouverture de la liste des commandes et toutes les heures par le cron d\'OpenCart (Système > Maintenance > Tâches cron, « cmi_payment »). Pour une vérification toutes les 10 minutes, appelez cette adresse depuis le cron du serveur, par exemple avec :';

// Description au paiement
$_['entry_description'] = 'Description au paiement';
$_['help_description'] = 'Texte facultatif affiché aux clients qui choisissent CMI, avant qu\'ils confirment la commande. Texte simple.';

// Avertissements des réglages
$_['warning_not_offered'] = 'CMI n\'est pas encore proposé au paiement : saisissez %s (onglet Connexion CMI).';
$_['warning_api_missing'] = 'Kit Complet sans ses identifiants API (manquants : %s). Tant qu\'ils ne sont pas saisis, l\'extension fonctionne comme le Kit Standard : pas de Confirmer, Annuler, Rembourser ni Vérifier sur CMI, ni de vérifications automatiques.';
$_['warning_no_https'] = 'La boutique n\'utilise pas HTTPS. Passez en HTTPS avant d\'encaisser de vrais paiements : CMI envoie le résultat du paiement à la boutique, et les clients y reviennent depuis la page de CMI.';
$_['text_and'] = ' et ';
