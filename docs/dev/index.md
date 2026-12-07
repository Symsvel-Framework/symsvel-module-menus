# Menus

Documentation développeur.

## Traductions Svelte

Pour chaque scope Svelte du module (bo, app, front), placer les dictionnaires dans `<scope>/src/lib/translations/<lang>.ts` uniquement si des libellés sont nécessaires. Format obligatoire : `export default {"title":"Texte"} as const;` (objet JSON strict, pas de code TypeScript exécuté par Tooling). Clé publique : `<scope>.menus.<key>`. Tooling déploie les fichiers sous `<scope>/src/lib/translations/menus/<lang>.ts`, puis Languages persiste les clés après migrations. Le dossier initial est vide ; ne pas inventer de clés.

## Fondations / Foundations

FR : [ADR proposée](../adr/0001-navigation-composition.md). `MenuTree::ordered()` valide les entrées d'un menu et retourne un parcours préfixe ordonné par position parmi les frères. Les blocs modulaires restent opaques. Aucune persistance, API ou interface de gestion n'est disponible. Les futures erreurs fonctionnelles exposées utiliseront les traductions natives.

EN: [Proposed ADR](../adr/0001-navigation-composition.md). `MenuTree::ordered()` validates entries in a single menu and returns a preorder traversal sorted by sibling position. Module blocks remain opaque. No persistence, API or menu management UI is available. Future exposed functional errors will use native translations.

## Persistance / Persistence

FR : deux tables manuelles DBAL, menu identifié par scope et clé, entrées ordonnées. Les identifiants d'entrées sont locaux au menu, le parent est validé par le domaine et non par une FK autoréférentielle. Un remplacement complet compare la génération attendue, puis supprime et réinsère les entrées dans la même transaction. Une lecture par jointure unique garantit la cohérence génération/arbre. Limite initiale : 1 000 entrées par menu, 100 libellés localisés par entrée. Le stockage de libellés dynamiques utilise du JSON texte portable ; les références page utilisent l'identité stable de Contents sans dépendance Composer ; routes et modules utilisent des clés canoniques, pas des chemins libres. Les liens externes acceptent HTTP(S) absolu sans identifiants. Le registre d'emplacements, les affectations, la résolution des références, les ACL, les langues actives, le rendu et l'échappement restent à implémenter. Les diagnostics internes seront traduits lorsqu'ils seront exposés à l'utilisateur. CI : SQLite réel et PostgreSQL/MySQL/MariaDB, migrations up/down, conflits, isolation et rollback.

EN: two manual DBAL tables store menus identified by scope and key, and ordered entries. Entry IDs are local to the menu; parents are validated by the domain rather than a self-referencing FK. Full replacement compares the expected generation, then deletes and reinserts entries in one transaction. A single joined read keeps generation and tree consistent. Initial limits: 1,000 entries per menu and 100 localized labels per entry. Runtime labels use portable JSON text; page references use stable Contents identity without a Composer dependency; route and module references use canonical keys rather than arbitrary paths. External links allow absolute HTTP(S) without credentials. Placement registry, assignments, target resolution, ACLs, active languages, rendering and escaping remain to be implemented. Internal diagnostics will be translated when exposed to users. CI uses real SQLite and PostgreSQL/MySQL/MariaDB, migration up/down, conflicts, isolation and rollback.
