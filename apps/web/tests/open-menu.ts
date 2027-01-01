/** All groups of the menu are open, so a test that says "this menu is not there" cannot pass only because a group is closed. menu.spec.ts tests the closed ones. */
const groups = 'Customers|New centres|Money|Help for centres|Shop|Website and words|Privacy, risks|System|Set-up|Daily work|Care|Hospital|Tests and pictures|Special care|Stock and store|Staff and quality';
export const openMenu = (...origins: string[]) => ({ cookies: [], origins: origins.map((origin) => ({ origin, localStorage: [{ name: 'bwm-menu-groups', value: groups }] })) });
