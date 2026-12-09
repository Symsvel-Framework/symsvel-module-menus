# Menus : administration / Administration

## FR

### Autorisations et emplacements

Dans le BO, la consultation de Menus exige `menus.list`, la création et la modification de l'arbre exigent `menus.edit`, l'affectation ou son retrait exige `menus.assign`. La liste de contenus rédactionnels exige également `contents.list` lorsque Contents est installé. Ces permissions ne donnent pas accès aux fonctionnalités ciblées par les liens.

Les shells natifs déclarent huit emplacements :

| Interface | Emplacements |
| --- | --- |
| BO | `shell.sidebar`, `shell.topbar` |
| App authentifiée | `shell.sidebar`, `shell.topbar` |
| App publique | `shell.main`, `shell.footer` |
| Front | `shell.main`, `shell.footer` |

L'App publique monte ses emplacements sur l'accueil, la politique de confidentialité et les pages rédactionnelles. Les emplacements d'interfaces absentes peuvent être préparés par anticipation. Un menu appartient à une seule interface et peut être affecté à plusieurs emplacements de cette interface.

### Composer un menu

1. Créer un menu avec une interface et une clé unique dans cette interface.
2. Ouvrir le menu, choisir la langue des libellés, puis ajouter les entrées souhaitées : Page, Route, Bloc de module, Lien externe, Groupe ou Séparateur.
3. Choisir la référence déclarée pour une route ou un bloc. Pour une page Contents, choisir son identité stable ; le titre rédactionnel de travail affiché dans le BO ne garantit pas sa publication. Une page publique doit avoir une révision publiée dans la langue demandée et une diffusion autorisée vers l'interface. Les pages Contents ne sont pas résolues dans le BO.
4. Saisir les libellés personnalisés par langue si nécessaire. Les groupes et liens externes nécessitent un libellé. Les liens externes acceptent HTTP(S) absolu, sans identifiants. Les routes et pages peuvent conserver le libellé issu de leur déclaration ou de la publication.
5. Organiser l'arborescence par glisser-déposer (avant, après, dans un parent ou à la racine), par les boutons de déplacement ou par le sélecteur de parent. Un bloc de module se déplace en entier : son propriétaire contrôle ses entrées internes. Les cycles et enfants de blocs modulaires ou séparateurs sont refusés. Le retrait d'une branche retire également ses descendants de l'arbre.
6. Enregistrer l'arborescence. Les changements ne sont pas effectifs avant l'enregistrement. Si un autre administrateur a modifié le menu, recharger la version enregistrée avant de recommencer ; les modifications non enregistrées sont perdues.

### Affecter et vérifier

Dans les emplacements du menu, affecter le menu à la zone souhaitée puis vérifier le rendu sur l'interface et avec un compte disposant des droits représentatifs. Retirer une affectation ne supprime pas le menu. Les changements de configuration sont des données runtime, sans rebuild nécessaire pour modifier les arbres ou leurs affectations. L'ajout d'un nouveau module ou d'une nouvelle déclaration de code suit néanmoins le cycle d'installation habituel.

Le serveur filtre les routes BO selon les ACL natives et le shell filtre encore selon les sondes d'accès des modules installés. L'App publique ne présente pas les routes réservées à une session. Un lien de menu ne constitue jamais une autorisation d'accès à la cible. Les routes App déclarées comme authentifiées sont destinées à tout utilisateur actif ; les contrôles métier restent dans le module cible.

Le BO préserve le tableau de bord, les accès autorisés à Paramètres et Menus, les alertes, le profil, la documentation et la déconnexion. Sans menu exploitable ou en maintenance fonctionnelle, la navigation native reste disponible. Les accès système App et les commandes GDPR restent également indépendants. Une référence devenue indisponible peut rester enregistrée pour une future remise en service ; elle n'accorde aucun accès. Les groupes ou blocs sans entrée visible sont masqués.

### Langues

La langue publique de la page rédactionnelle ou la langue UI normalisée sélectionne le menu. Les libellés personnalisés utilisent la langue exacte puis l'anglais ; les libellés techniques utilisent les dictionnaires natifs et leur repli anglais. Une page sans publication dans la langue exacte n'est pas remplacée par une autre traduction. Vérifier les libellés FR et EN avant mise en service.

## EN

### Permissions and placements

BO Menus requires `menus.list` to read, `menus.edit` to create or edit trees, and `menus.assign` to assign or clear placements. The editorial content catalogue also requires `contents.list` when Contents is installed. These permissions do not authorize the linked features.

Native shells declare eight placements:

| Interface | Placements |
| --- | --- |
| BO | `shell.sidebar`, `shell.topbar` |
| Authenticated App | `shell.sidebar`, `shell.topbar` |
| Public App | `shell.main`, `shell.footer` |
| Front | `shell.main`, `shell.footer` |

Public App mounts these placements on home, privacy and editorial pages. Placements for absent interfaces can be configured ahead of installation. Each menu belongs to one interface and may be assigned to several placements within that interface.

### Compose a menu

1. Create a menu with an interface and a key unique within it.
2. Open it, select a label language and add entries: Page, Route, Module block, External link, Group or Separator.
3. Select a declared route/block reference. For a Contents page, select its stable identity; a working editorial title displayed in BO does not imply publication. A public page requires an exact-language published revision and exposure to that interface. Contents pages are not resolved in BO.
4. Enter localized custom labels where needed. Groups and external links require a label. External links accept absolute HTTP(S) URLs without credentials. Routes and pages may use their declared or published label.
5. Arrange the tree with drag-and-drop (before, after, inside a parent or at root), movement buttons or the parent selector. A module block moves as a whole; its owner controls internal entries. Cycles and children of module blocks/separators are rejected. Removing a branch also removes its descendants from the tree.
6. Save the tree. Changes take effect only after saving. If another administrator has changed the menu, reload the saved version before resuming; unsaved edits are lost.

### Assign and verify

Assign the menu to the desired placement, then verify its rendering in the target interface with a representative account. Clearing an assignment does not delete the menu. Configuration changes are runtime data: tree and placement edits do not require a rebuild. Installing a new module or new code declaration still follows the normal installation lifecycle.

The server filters BO routes through native ACLs and the shell also filters using installed module access probes. Public App does not show session-only routes. A menu link never grants access to the target. Authenticated App route declarations are intended for all active users; business access checks remain in the owning feature.

BO preserves Dashboard, authorized Settings and Menus access, alerts, profile, documentation and logout. Missing/unusable menus or functional maintenance retain native navigation. App system access and GDPR controls remain independent. Unavailable references may be retained for later recovery but never grant access. Groups or blocks with no visible entry are hidden.

### Languages

The editorial page's public language or normalized UI language selects the menu. Custom labels use the exact language then English; technical labels use native dictionaries and their English fallback. A page missing an exact-language publication is not replaced by another translation. Verify both FR and EN labels before deployment.


## Reprise des emplacements natifs (chantier draft) / Native slots redesign (draft)

FR : la future administration expose directement la sidebar BO, les trois menus App et les deux menus Front lorsque ces interfaces existent. La lecture nécessite menus.list ; la modification menus.edit ; changer l'activation App nécessite également menus.assign. Désactiver App conserve son arbre. BO et Front ne sont pas désactivables. L'interface actuelle reste transitoirement en place sur la branche de travail ; ce contrat n'est pas encore une fonctionnalité livrée.

EN: the new administration exposes the BO sidebar, three App menus and two Front menus when installed. Read requires menus.list; edit requires menus.edit; changing App activation also requires menus.assign. Disabling App retains its tree. BO and Front cannot be disabled. The existing UI remains temporarily on the working branch; this is not yet a delivered feature.


## Nouvelle page de gestion / New administration page

FR : sélectionner BO, App ou Front (selon les composants installés), puis l'emplacement natif. BO : déplacer les entrées natives et ajouter groupes/séparateurs ; ne pas créer de route ni modifier les libellés natifs. App : choisir sidebar, navigation principale ou footer et activer/désactiver sans perte des items. Front : navigation principale et footer. Les boutons de déplacement et le choix de parent complètent le glisser-déposer. Le bandeau Languages distingue langue d'interface et langue d'édition ; la structure est commune aux langues. Enregistrer ou recharger avant de changer de menu. Les associations de contenu seront ajoutées dans la reprise Contents.

EN: select BO, App or Front (installed components only), then a fixed slot. BO: reorder native entries and add groups/separators; no arbitrary routes or native-label changes. App: sidebar, main or footer, with activation preserving items. Front: main and footer. Move buttons and parent selection complement drag and drop. The native language banner separates interface and editing languages; structure is shared. Save or reload before switching menus. Content association follows in the Contents redesign.


FR : si une ancienne barre supérieure App distincte est détectée, le menu principal présente un avertissement. L'ancien arbre est conservé sans fusion automatique ; décider sa reprise avant la publication stable. EN: a distinct old App top bar triggers a warning in the main editor. The original tree is retained without automatic merging; reconcile before stable publication.

FR : aucune création ni affectation arbitraire de menu n'est accessible par API. EN: arbitrary menu creation and assignment are no longer available through the API.


## Associations rédactionnelles / Editorial memberships

FR : GET/PUT /apibo/menus/content/{id} est propriétaire Menus. Le service optionnel ContentsMenuEligibility réutilise ContentExposure.settings() sans dépendance Composer ; identifiant inconnu ou service absent donne 404. Lecture menus:list + contents:list ; écriture menus:edit + contents:edit du même principal. Chaque sélection contient scope/key/selected/generation/placementGeneration pour tous les emplacements App/Front installés, y compris désactivés ; BO exclu. Écriture atomique, aucune activation implicite ; nouvelle association à la racine, conservation des positions existantes, retrait du lien seul (enfants remontés au parent), publication indépendante. ContentMenuSelector.svelte est fourni par Menus, non encore monté dans Contents. Le contenu doit disposer d'un ID avant l'enregistrement des associations ; l'orchestration de création reste au chantier Contents. Tests sur quatre BDD, qualification assemblée et intégration future requises.

EN: Menus owns GET/PUT /apibo/menus/content/{id}. Optional ContentsMenuEligibility reuses ContentExposure.settings() without a Composer dependency; unknown content or missing service returns 404. Read requires menus:list and contents:list; write requires menus:edit and contents:edit for the same principal. Selection includes scope/key/selected/generation/placementGeneration for all installed App/Front slots, including disabled ones; BO excluded. Atomic write, no implicit activation; append at root, retain existing positions, remove only matching links (promote children), independent publication. Menus provides ContentMenuSelector.svelte, not yet mounted in Contents. The content must have an ID before membership save; creation orchestration belongs to the later Contents work. Four-database tests, assembled qualification and future integration required.


FR : l'éditeur Menus réutilise le catalogue BO de titres Contents, paginé par 100, uniquement lorsqu'un arbre contient des références éditoriales. Les titres suivent la langue de traduction exacte ; en cas de catalogue indisponible ou de titre absent, la référence stable reste visible et conservée. Le bouton de pagination permet de retrouver les autres titres sans lecture globale non bornée. Aucun accès Contents supplémentaire en BO sidebar. Les intitulés des emplacements natifs utilisent les dictionnaires Menus FR/EN si les traductions générées sont absentes.

EN: the Menus editor reuses the existing BO Contents title catalogue, paginated by 100, only for trees containing editorial references. Titles follow the exact translation locale; missing or inaccessible metadata retains the stable reference. Pagination retrieves further titles without an unbounded catalogue read. No additional Contents access for the BO sidebar. Native placement labels fall back to the FR/EN Menus dictionaries when generated translations are missing.


## Ergonomie des groupes et traduction / Group UX and translation

FR : formulaire d'ajout au-dessus de l'arbre, poignée de glisser-déposer avec alternative clavier par activation puis destination, retrait des boutons Monter/Descendre. Les groupes sont à la racine uniquement ; seuls les groupes acceptent des enfants. Le BO ne propose pas de parent aux groupes. Le serveur refuse ces imbrications invalides sur toute sauvegarde native ; les anciennes compositions restent lisibles et peuvent être réorganisées sans suppression. Dans les sidebars BO/App, les groupes sont repliés par défaut, basculent au clic et restent ouverts si un descendant correspond à la route active. Les liens internes actifs sont identifiés, et l'indentation est renforcée. Les menus principaux et footers ne sont pas modifiés. Le bandeau d'édition est visible uniquement si le réglage natif languages.multilingual vaut 1 ; en mode monolingue la langue principale est utilisée, y compris si des langues sont en préouverture. Le paramètre est lu via SettingManager dans le contrat natif Menus, sans ACL Settings supplémentaire. Les traductions existantes sont conservées.

EN: the entry form precedes the tree, drag handles support native drag and drop and keyboard activation followed by a destination; up/down buttons are removed. Groups are root-only and only groups may contain children. The BO does not offer a parent selector for groups. The server rejects invalid nesting on native saves; historical compositions remain readable and can be reorganized without deletion. BO/App sidebar groups start collapsed, toggle on click and stay open if a descendant matches the active route. Active internal links are marked and indentation increased. Main menus and footers are unchanged. The editing language bar appears only when the native languages.multilingual setting is 1; single-language editing uses the primary language even when additional languages are pre-open. Menus reads the setting via SettingManager without additional Settings ACL. Existing translations are preserved.


FR : le dépôt natif s'effectue directement sur une ligne, dans sa moitié supérieure/inférieure pour réordonner, ou au centre d'un groupe pour y insérer un enfant. L'indicateur visuel ne modifie pas la géométrie de l'arbre pendant le drag. Une zone permanente en fin d'arbre permet de ramener une entrée à la racine. Les boutons de destination apparaissent uniquement après activation clavier/clic de la poignée, pas pendant un drag natif. Aucun parent déroulant pour les séparateurs ; leur position et leur groupe restent modifiables par glisser-déposer ou alternative clavier. EN: native drops target the row directly, upper/lower half for reordering or the center of a group to insert a child. The visual preview does not change tree geometry during a drag. A permanent bottom target returns an entry to root. Destination buttons appear only after keyboard/click activation of a handle, not during native drag. Separators have no parent dropdown; their placement remains editable by dragging or keyboard.

FR : ContentsMenuEligibility utilise menuScopes() lorsqu'il est disponible, sinon le contrat settings() historique. Les articles rattachés ne peuvent acquérir de nouvelles associations directes ; les liens existants conservent leur position et peuvent être retirés. Aucune modification du rendu public ou de la publication, aucune dépendance Composer circulaire. Tests : conservation, rejet atomique d'une nouvelle association, retrait et rééligibilité après retour à la racine. EN: ContentsMenuEligibility uses menuScopes() when available, otherwise the historical settings() contract. Attached articles cannot acquire new direct memberships; existing links retain their position and may be removed. No publication or public rendering changes and no circular Composer dependency. Tests cover preservation, atomic rejection of new membership, removal and eligibility after return to root.

FR : les entrées éditoriales sans libellé personnalisé utilisent le titre exact de la langue choisie, la clé déclarée le cas échéant, ou le message traduit « Sans titre dans cette langue ». Si la référence n'est pas présente dans le catalogue chargé, le message « Référence indisponible (conservée) » remplace l'identifiant technique ; la référence reste intacte, et charger la suite du catalogue peut rendre son titre disponible. EN: editorial entries without a custom label use the exact-language title, declared key if applicable, or localized “Untitled in this language”. References absent from the loaded catalogue use “Unavailable reference (retained)” instead of a technical identity; the reference remains intact, and loading further catalogue pages may resolve its title.
