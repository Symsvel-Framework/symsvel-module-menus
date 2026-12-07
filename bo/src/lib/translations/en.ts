export default {
  "title": "Menus",
  "permissions": {
    "list": "Read menus and their placements",
    "edit": "Create and edit menus",
    "assign": "Assign menus to placements"
  },
  "errors": {
    "invalid_request": "Invalid data.",
    "unauthorized": "Session expired.",
    "forbidden": "Access denied.",
    "not_found": "Menu or placement not found.",
    "conflict": "Menu has changed or a value already exists.",
    "unavailable": "Service unavailable."
  }
} as const;
