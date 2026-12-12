import { colors, shadow } from './tokens';

/** Recolore o mesmo objeto de tokens. Os componentes continuam lendo `colors`. */
export function applyFieldChrome(patch: Partial<typeof colors>): void {
  Object.assign(colors, patch);

  const tint = colors.ink;

  (Object.keys(shadow) as Array<keyof typeof shadow>).forEach((key) => {
    shadow[key].shadowColor = tint;
  });
}
