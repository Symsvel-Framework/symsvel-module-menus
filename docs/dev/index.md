# Menus

Documentation développeur.

## Traductions Svelte

Pour chaque scope Svelte du module (bo, app, front), placer les dictionnaires dans `<scope>/src/lib/translations/<lang>.ts` uniquement si des libellés sont nécessaires. Format obligatoire : `export default {"title":"Texte"} as const;` (objet JSON strict, pas de code TypeScript exécuté par Tooling). Clé publique : `<scope>.menus.<key>`. Tooling déploie les fichiers sous `<scope>/src/lib/translations/menus/<lang>.ts`, puis Languages persiste les clés après migrations. Le dossier initial est vide ; ne pas inventer de clés.

## Fondations / Foundations

FR : [ADR proposée](../adr/0001-navigation-composition.md). `MenuTree::ordered()` valide les entrées d'un menu et retourne un parcours préfixe ordonné par position parmi les frères. Les blocs modulaires restent opaques. Aucune persistance, API ou interface de gestion n'est disponible. Les futures erreurs fonctionnelles exposées utiliseront les traductions natives.

EN: [Proposed ADR](../adr/0001-navigation-composition.md). `MenuTree::ordered()` validates entries in a single menu and returns a preorder traversal sorted by sibling position. Module blocks remain opaque. No persistence, API or menu management UI is available. Future exposed functional errors will use native translations.
