# ADR 0001: Navigation composition / Composition de la navigation

Status / Statut: proposed for review / proposé pour revue.

## FR

Menus porte la composition et le positionnement de la navigation, indépendamment de Contents et des modules métier. Les hôtes déclarent les emplacements disponibles ; les modules déclarent leurs blocs, leurs routes et les conditions d'accès. L'administrateur positionne le bloc complet, sans modifier son arborescence interne. Les pages sont référencées par identité stable.

L'arborescence administrable repose sur un parent et une position par entrée, dans un menu donné. La première brique pure valide les identifiants, les types, les parents, les positions distinctes parmi les frères, les cycles et les blocs modulaires indivisibles. Un séparateur ne peut pas avoir d'enfant. Le niveau est dérivé, non persisté. Les entrées internes d'un bloc sont résolues par son propriétaire et ne figurent pas dans cet arbre.

Le catalogue existant de navigation BO, ses sondes ACL et les alertes doivent être préservés. Les hôtes restent propriétaires du rendu, des emplacements et des accès système de secours ; le mode maintenance ne doit pas être contourné. Le stockage, la résolution des références, la disponibilité, les ACL serveur, le multilingue et les écritures atomiques seront qualifiés séparément. FR/EN et fallback EN sont obligatoires pour les interfaces ; les libellés éditoriaux localisés sont des données runtime.

## EN

Menus owns navigation composition and positioning, independently of Contents and business modules. Hosts declare available placements; modules declare their blocks, routes and access conditions. Administrators position whole blocks without editing their internal trees. Pages are referenced by stable identity.

An editable tree uses a parent and position for each entry in one menu. The initial pure primitive validates identifiers, kinds, parents, distinct sibling positions, cycles and indivisible module blocks. Separators cannot have children. Depth is derived, not stored. Internal block entries are resolved by their owner and are not part of this tree.

The existing BO navigation catalogue, ACL probes and alerts must be preserved. Hosts own rendering, placements and recovery access; maintenance must not be bypassed. Persistence, reference resolution, availability, server ACL checks, localization and atomic writes require separate qualification. Native interfaces must be bilingual FR/EN with English fallback; localized editorial labels are runtime data.

## Validation / Qualification

Unit tests exercise tree invariants and deterministic traversal. This lot adds no schema, API, UI, native manifest integration or authorization changes. Four-database tests, assembled CI and user-approved local crash tests remain mandatory before release.


## Revue du 8 décembre / December 8 review

FR : la navigation native ne présente plus de catalogue de menus à créer. Le contrat d'administration est BO sidebar ; App sidebar, principal et footer ; Front principal et footer. BO est toujours disponible ; App/Front dépendent des origines runtime configurées par Setup. Le menu principal App utilise l'identité `shell.main` dans les deux contextes ; le raccordement des shells doit encore être qualifié. Les arbres restent propriétaires de Menus, un arbre par emplacement ; App seule peut désactiver un emplacement sans effacer son arbre. Une mutation compare les générations de l'arbre et de l'emplacement dans une transaction. Une lecture n'initialise pas de données. Le BO ne doit pas accepter de liens arbitraires ni perdre les entrées natives. Les références éditoriales et leur association restent dans Menus ; Contents les sélectionnera par un composant fourni par Menus, après validation utilisateur du chantier Menus.

EN: native administration no longer exposes a user-created menu catalogue. The contract is BO sidebar; App sidebar, main and footer; Front main and footer. BO is always available; App/Front depend on Setup runtime origins. App main uses the `shell.main` identity in both contexts; host integration still requires qualification. Menus owns one tree per slot; only App may disable a slot without deleting its tree. Writes compare both tree and placement generations in one transaction. Reads never initialize data. BO must reject arbitrary links and preserve native entries. Menus owns editorial references and membership; Contents will use the component provided by Menus after user acceptance of Menus.

Transition: retain the existing generic API and legacy shell declarations only on the working draft until the fixed-slot API and host consumers are replaced together. Never silently discard two distinct legacy trees. The old App topbar is retained until its transition is explicitly handled. This is not a stable-release migration or a completed UI.


FR : les trois emplacements App sont raccordés sans quatrième emplacement. Si une ancienne affectation topbar non vide diffère de main, elle est conservée, signalée dans l'administration et non rendue. Aucune fusion automatique ; la reprise des données historiques reste une condition de qualification. EN: the three App slots are mounted without a fourth. A distinct nonempty legacy topbar assignment is retained, flagged in administration and not rendered. No automatic merge; historical data reconciliation remains a qualification gate.

FR : les endpoints génériques ont été retirés ; le catalogue BO central est supprimé, les identités ACL symboliques sont résolues par les déclarations Svelte sondées. EN: generic endpoints and the central BO route list are removed; symbolic ACL identities resolve through probed Svelte declarations.


## Associations rédactionnelles / Editorial memberships

FR : GET/PUT /apibo/menus/content/{id} est propriétaire Menus. Le service optionnel ContentsMenuEligibility réutilise ContentExposure.settings() sans dépendance Composer ; identifiant inconnu ou service absent donne 404. Lecture menus:list + contents:list ; écriture menus:edit + contents:edit du même principal. Chaque sélection contient scope/key/selected/generation/placementGeneration pour tous les emplacements App/Front installés, y compris désactivés ; BO exclu. Écriture atomique, aucune activation implicite ; nouvelle association à la racine, conservation des positions existantes, retrait du lien seul (enfants remontés au parent), publication indépendante. ContentMenuSelector.svelte est fourni par Menus, non encore monté dans Contents. Le contenu doit disposer d'un ID avant l'enregistrement des associations ; l'orchestration de création reste au chantier Contents. Tests sur quatre BDD, qualification assemblée et intégration future requises.

EN: Menus owns GET/PUT /apibo/menus/content/{id}. Optional ContentsMenuEligibility reuses ContentExposure.settings() without a Composer dependency; unknown content or missing service returns 404. Read requires menus:list and contents:list; write requires menus:edit and contents:edit for the same principal. Selection includes scope/key/selected/generation/placementGeneration for all installed App/Front slots, including disabled ones; BO excluded. Atomic write, no implicit activation; append at root, retain existing positions, remove only matching links (promote children), independent publication. Menus provides ContentMenuSelector.svelte, not yet mounted in Contents. The content must have an ID before membership save; creation orchestration belongs to the later Contents work. Four-database tests, assembled qualification and future integration required.


## Ergonomie des groupes et traduction / Group UX and translation

FR : formulaire d'ajout au-dessus de l'arbre, poignée de glisser-déposer avec alternative clavier par activation puis destination, retrait des boutons Monter/Descendre. Les groupes sont à la racine uniquement ; seuls les groupes acceptent des enfants. Le BO ne propose pas de parent aux groupes. Le serveur refuse ces imbrications invalides sur toute sauvegarde native ; les anciennes compositions restent lisibles et peuvent être réorganisées sans suppression. Dans les sidebars BO/App, les groupes sont repliés par défaut, basculent au clic et restent ouverts si un descendant correspond à la route active. Les liens internes actifs sont identifiés, et l'indentation est renforcée. Les menus principaux et footers ne sont pas modifiés. Le bandeau d'édition est visible uniquement si le réglage natif languages.multilingual vaut 1 ; en mode monolingue la langue principale est utilisée, y compris si des langues sont en préouverture. Le paramètre est lu via SettingManager dans le contrat natif Menus, sans ACL Settings supplémentaire. Les traductions existantes sont conservées.

EN: the entry form precedes the tree, drag handles support native drag and drop and keyboard activation followed by a destination; up/down buttons are removed. Groups are root-only and only groups may contain children. The BO does not offer a parent selector for groups. The server rejects invalid nesting on native saves; historical compositions remain readable and can be reorganized without deletion. BO/App sidebar groups start collapsed, toggle on click and stay open if a descendant matches the active route. Active internal links are marked and indentation increased. Main menus and footers are unchanged. The editing language bar appears only when the native languages.multilingual setting is 1; single-language editing uses the primary language even when additional languages are pre-open. Menus reads the setting via SettingManager without additional Settings ACL. Existing translations are preserved.

FR : ContentsMenuEligibility utilise menuScopes() lorsqu'il est disponible, sinon le contrat settings() historique. Les articles rattachés ne peuvent acquérir de nouvelles associations directes ; les liens existants conservent leur position et peuvent être retirés. Aucune modification du rendu public ou de la publication, aucune dépendance Composer circulaire. Tests : conservation, rejet atomique d'une nouvelle association, retrait et rééligibilité après retour à la racine. EN: ContentsMenuEligibility uses menuScopes() when available, otherwise the historical settings() contract. Attached articles cannot acquire new direct memberships; existing links retain their position and may be removed. No publication or public rendering changes and no circular Composer dependency. Tests cover preservation, atomic rejection of new membership, removal and eligibility after return to root.
