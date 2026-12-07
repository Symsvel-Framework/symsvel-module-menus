export default {
  "title": "Menus",
  "permissions": {
    "list": "Consulter les menus et leurs emplacements",
    "edit": "Créer et modifier les menus",
    "assign": "Affecter les menus aux emplacements"
  },
  "errors": {
    "invalid_request": "Données invalides.",
    "unauthorized": "Session expirée.",
    "forbidden": "Action interdite.",
    "not_found": "Menu ou emplacement introuvable.",
    "conflict": "Le menu a changé ou une donnée existe déjà.",
    "unavailable": "Service indisponible."
  }
} as const;
