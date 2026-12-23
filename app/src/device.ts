/** Nom lisible d'un appareil d'après son en-tête User-Agent : « Chrome sur Android ». */
export function deviceName(userAgent: string | null): string {
  const ua = userAgent ?? ''
  const find = (list: [RegExp, string][]) => list.find(([pattern]) => pattern.test(ua))?.[1]
  // L'ordre compte : Edge et Chrome se disent aussi Safari, Android se dit aussi Linux.
  const browser = find([[/Edg(A|iOS)?\//, 'Edge'], [/SamsungBrowser/, 'Samsung Internet'], [/Firefox|FxiOS/, 'Firefox'],
    [/Chrome|CriOS/, 'Chrome'], [/Safari|iPhone|iPad/, 'Safari']])
  const system = find([[/iPhone/, 'iPhone'], [/iPad/, 'iPad'], [/Android/, 'Android'], [/Windows/, 'Windows'],
    [/Macintosh/, 'Mac'], [/Linux/, 'Linux']])
  return browser && system ? `${browser} sur ${system}` : browser ?? system ?? 'Appareil inconnu'
}
