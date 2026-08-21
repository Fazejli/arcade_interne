<?php

declare(strict_types=1);

// Table de routage — consommée par App\Http\Router (étape 4).
// 'acces' :
//   'public'      -> aucune authentification
//   'auth'        -> n'importe quel compte connecté (root ou non)
//   'perm:xxx'    -> connecté + (est_root OU permissions_utilisateur[xxx] = true)
//   'root'        -> réservé au compte root

use App\Auth\AccountController;
use App\Auth\AuthController;
use App\Blocs\BlocController;
use App\Blocs\CatalogueController;
use App\Charte\CharteController;
use App\Images\ImageController;
use App\Planning\AtelierController;
use App\Planning\CycleController;
use App\Scripts\CommentController;
use App\Scripts\FolderController;
use App\Scripts\ScriptController;
use App\Notifications\MessageController;
use App\Videos\VideoController;

return [

    // --- Auth ---
    ['POST',   '/api/auth/login',                 AuthController::class,    'login',   'public'],
    ['POST',   '/api/auth/logout',                AuthController::class,    'logout',  'auth'],
    ['GET',    '/api/auth/me',                    AuthController::class,    'me',      'auth'],
    ['PATCH',  '/api/auth/mot-de-passe',           AuthController::class,    'changerMotDePasse', 'auth'],

    // --- Comptes (root uniquement, jamais configurable) ---
    // /annuaire est placé avant /{id} : le Router prend la première route qui
    // correspond, et {id} matcherait aussi le mot "annuaire" sinon.
    ['GET',    '/api/comptes/annuaire',            AccountController::class, 'annuaire', 'auth'],
    ['GET',    '/api/comptes',                    AccountController::class, 'list',    'root'],
    ['POST',   '/api/comptes',                    AccountController::class, 'create',  'root'],
    ['GET',    '/api/comptes/{id}',                AccountController::class, 'show',    'root'],
    ['GET',    '/api/comptes/{id}/activite',       AccountController::class, 'activite', 'root'],
    ['PATCH',  '/api/comptes/{id}',                AccountController::class, 'update',  'root'],
    ['DELETE', '/api/comptes/{id}',                AccountController::class, 'delete',  'root'],

    // --- Dossiers (arborescence libre) ---
    ['GET',    '/api/dossiers',                    FolderController::class, 'tree',    'auth'],
    ['POST',   '/api/dossiers',                    FolderController::class, 'create',  'perm:ecrire_scripts'],
    ['PATCH',  '/api/dossiers/{id}',                FolderController::class, 'update',  'perm:ecrire_scripts'],
    ['DELETE', '/api/dossiers/{id}',                FolderController::class, 'delete',  'perm:ecrire_scripts'],

    // --- Scripts ---
    ['GET',    '/api/scripts',                     ScriptController::class, 'list',    'auth'],
    ['GET',    '/api/scripts/{id}',                 ScriptController::class, 'show',    'auth'],
    ['POST',   '/api/scripts',                     ScriptController::class, 'create',  'perm:ecrire_scripts'],
    ['PATCH',  '/api/scripts/{id}',                 ScriptController::class, 'update',  'perm:ecrire_scripts'],
    ['PATCH',  '/api/scripts/{id}/statut',          ScriptController::class, 'changeStatus', 'perm:ecrire_scripts'],
    ['PATCH',  '/api/scripts/{id}/lien-frameio',    ScriptController::class, 'updateFrameioLink', 'perm:editer_lien_frameio'],
    ['POST',   '/api/scripts/{id}/archiver',        ScriptController::class, 'archive', 'perm:ecrire_scripts'],
    ['POST',   '/api/scripts/{id}/reconnaitre-blocs', ScriptController::class, 'recognizeBlocs', 'perm:ecrire_scripts'],
    ['DELETE', '/api/scripts/{id}',                 ScriptController::class, 'delete',  'root'],

    // --- Commentaires / annotations ---
    ['GET',    '/api/scripts/{id}/commentaires',    CommentController::class, 'list',   'auth'],
    ['POST',   '/api/scripts/{id}/commentaires',    CommentController::class, 'create', 'perm:commenter'],
    ['PATCH',  '/api/commentaires/{id}',            CommentController::class, 'update', 'perm:commenter'],
    ['DELETE', '/api/commentaires/{id}',            CommentController::class, 'delete', 'perm:commenter'],

    // --- Planning (cycles d'ateliers, indépendant du catalogue de blocs) ---
    ['GET',    '/api/cycles',                        CycleController::class,   'list',   'auth'],
    ['POST',   '/api/cycles',                        CycleController::class,   'create', 'perm:gerer_planning'],
    ['PATCH',  '/api/cycles/{id}',                    CycleController::class,   'update', 'perm:gerer_planning'],
    ['DELETE', '/api/cycles/{id}',                    CycleController::class,   'delete', 'perm:gerer_planning'],
    ['GET',    '/api/ateliers',                     AtelierController::class, 'list',   'auth'],
    ['GET',    '/api/ateliers/{id}',                 AtelierController::class, 'show',   'auth'],
    ['POST',   '/api/ateliers',                     AtelierController::class, 'create', 'perm:gerer_planning'],
    ['PATCH',  '/api/ateliers/{id}',                 AtelierController::class, 'update', 'perm:gerer_planning'],
    ['DELETE', '/api/ateliers/{id}',                 AtelierController::class, 'delete', 'perm:gerer_planning'],

    // --- Charte DA (document unique) ---
    ['GET',    '/api/charte',                       CharteController::class, 'show',    'auth'],
    ['PUT',    '/api/charte',                       CharteController::class, 'update',  'perm:editer_charte'],

    // --- Catalogue de blocs Scratch ---
    ['GET',    '/api/types-bloc',                   BlocController::class,   'listTypes', 'perm:consulter_blocs'],
    ['GET',    '/api/blocs',                        BlocController::class,   'list',      'perm:consulter_blocs'],
    ['POST',   '/api/blocs',                        BlocController::class,   'create',    'root'],
    ['PATCH',  '/api/blocs/{id}',                    BlocController::class,   'update',    'root'],
    ['DELETE', '/api/blocs/{id}',                    BlocController::class,   'delete',    'root'],

    // --- Catalogues additionnels (génériques, créés librement par root) ---
    ['GET',    '/api/catalogues',                    CatalogueController::class, 'listCatalogues', 'perm:consulter_blocs'],
    ['POST',   '/api/catalogues',                    CatalogueController::class, 'createCatalogue', 'root'],
    ['PATCH',  '/api/catalogues/{id}',                CatalogueController::class, 'updateCatalogue', 'root'],
    ['DELETE', '/api/catalogues/{id}',                CatalogueController::class, 'deleteCatalogue', 'root'],
    ['GET',    '/api/catalogues/{id}/entrees',        CatalogueController::class, 'listEntries',     'perm:consulter_blocs'],
    ['POST',   '/api/catalogues/{id}/entrees',        CatalogueController::class, 'createEntry',     'root'],
    ['PATCH',  '/api/entrees-catalogue/{id}',          CatalogueController::class, 'updateEntry',     'root'],
    ['DELETE', '/api/entrees-catalogue/{id}',          CatalogueController::class, 'deleteEntry',     'root'],

    // --- Images ---
    // Aucune des 7 permissions listées ne couvre explicitement les images :
    // gestion (upload/suppression) laissée à root pour l'instant, lecture ouverte
    // à tout compte connecté. À corriger si une permission dédiée est voulue.
    ['GET',    '/api/images',                       ImageController::class, 'list',     'auth'],
    ['POST',   '/api/images',                       ImageController::class, 'upload',   'root'],
    ['DELETE', '/api/images/{id}',                   ImageController::class, 'delete',   'root'],

    // --- Vidéos ---
    // Le dépôt du fichier lui-même passe par tusd (/files/, hors API REST) ;
    // ces routes ne gèrent que les métadonnées et le suivi de transfert.
    ['GET',    '/api/scripts/{id}/videos',           VideoController::class, 'list',     'auth'],
    ['GET',    '/api/videos/{id}',                    VideoController::class, 'show',     'auth'],

    // Appelé uniquement par tusd (hooks-http), jamais par un navigateur.
    // 'public' au sens du Router (pas de jeton de session) mais protégé par
    // l'isolation réseau : cette route n'est joignable que via le port interne
    // 8081 de nginx, jamais publié vers l'hôte (voir docker-compose.yml).
    ['POST',   '/api/webhooks/tusd',                  VideoController::class, 'tusdWebhook', 'public'],

    // --- Messages (destinataire = compte existant) ---
    // root voit tout ; les autres ne voient que leurs messages (filtré dans
    // le contrôleur, pas ici) — d'où 'auth' pour list/show plutôt qu'un perm.
    ['GET',    '/api/messages',                       MessageController::class, 'list',   'auth'],
    ['GET',    '/api/messages/{id}',                   MessageController::class, 'show',   'auth'],
    ['POST',   '/api/messages',                       MessageController::class, 'create', 'perm:envoyer_message'],

];
