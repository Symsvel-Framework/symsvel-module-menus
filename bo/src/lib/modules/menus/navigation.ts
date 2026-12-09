import fr from '../../translations/menus/fr';
import en from '../../translations/menus/en';

export const boNavigation = {
  path: '/menus', label: { fr: fr.title, en: en.title }, resource: 'menus', action: 'list', probe: '/apibo/menus'
} as const;
