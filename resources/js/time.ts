// Timestamps are stored in UTC. Show them in the workspace's preferred timezone (Settings > Preferred
// timezone), falling back to the viewer's own timezone, and label the zone that was actually used.
const NAIVE = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/

export function parseUtc(value: string | number | Date | null | undefined): Date | null {
  if (value === null || value === undefined || value === '') return null
  if (value instanceof Date) return value
  if (typeof value === 'string' && NAIVE.test(value.trim())) value = value.trim().replace(' ', 'T') + 'Z'
  const d = new Date(value)
  return Number.isNaN(d.getTime()) ? null : d
}

export function displayZone(preferred?: string | null): string {
  const browser = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
  if (!preferred) return browser
  try { new Intl.DateTimeFormat('en-US', { timeZone: preferred }); return preferred } catch { return browser }
}

export function zoneLabel(zone: string, at: Date = new Date()): string {
  const short = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'short' }).formatToParts(at).find(p => p.type === 'timeZoneName')?.value
  const city = zone.split('/').pop()?.replaceAll('_', ' ') || zone
  return short && short !== city ? `${city} time, ${short}` : `${city} time`
}

export function formatWhen(value: string | number | Date | null | undefined, zone: string): string {
  const d = parseUtc(value)
  if (!d) return ''
  const text = new Intl.DateTimeFormat('en-US', { timeZone: zone, dateStyle: 'medium', timeStyle: 'short' }).format(d)
  const short = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'short' }).formatToParts(d).find(p => p.type === 'timeZoneName')?.value
  return short ? `${text} ${short}` : text
}
