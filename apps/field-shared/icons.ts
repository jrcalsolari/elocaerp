/** Nomes estáveis → glyph FontAwesome6 (tabs RF APC-01). */
export const tabIcons = {
  activities: 'clipboard-list',
  map: 'map-location-dot',
  notifications: 'bell',
  menu: 'bars',
} as const;

/** Ações do menu ☰ na execução da visita (RF APC-02). */
/** Ícones recorrentes em botões (FontAwesome6). */
export const buttonIcons = {
  route: 'route',
  navigate: 'location-arrow',
  optimize: 'wand-magic-sparkles',
  reorder: 'arrow-down-up-across-line',
  save: 'floppy-disk',
  cancel: 'xmark',
  check: 'circle-check',
  next: 'forward',
  refresh: 'rotate',
  map: 'map-location-dot',
  photo: 'camera',
  signature: 'pen-nib',
  expense: 'wallet',
  share: 'share-from-square',
  login: 'right-to-bracket',
  continue: 'arrow-right',
  openVisit: 'door-open',
  sync: 'cloud-arrow-up',
  close: 'xmark',
  send: 'paper-plane',
  form: 'clipboard-check',
} as const;

export type ButtonIconName = (typeof buttonIcons)[keyof typeof buttonIcons];

export const visitMenuIcons = {
  signature: 'pen-nib',
  pending: 'list-check',
  expense: 'wallet',
  shareTracking: 'share-from-square',
  shareMaps: 'location-arrow',
  enRoute: 'car-side',
  offlineQueue: 'cloud-arrow-up',
} as const;
