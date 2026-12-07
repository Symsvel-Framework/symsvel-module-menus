import { describe, expect, it } from 'vitest';
import { moduleId } from '../src/lib/modules/menus';

describe('menus module', () => {
  it('exports its identifier', () => {
    expect(moduleId).toBe('menus');
  });
});
