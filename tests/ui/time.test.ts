import {describe,expect,it} from 'vitest';
import {displayZone,formatWhen,parseUtc,zoneLabel} from '../../resources/js/time';

describe('workspace timezone display',()=>{
  it('treats stored timestamps without a zone as UTC',()=>{
    expect(parseUtc('2026-12-05 10:26:02')?.toISOString()).toBe('2026-12-05T10:26:02.000Z');
    expect(parseUtc('2026-12-05T10:26:02.000000Z')?.toISOString()).toBe('2026-12-05T10:26:02.000Z');
  });
  it('shows the workspace zone and labels it',()=>{
    expect(formatWhen('2026-12-05 10:26:02','America/New_York')).toContain('5:26');
    expect(formatWhen('2026-12-05 10:26:02','America/New_York')).toMatch(/EST$/);
    expect(formatWhen('2026-12-05T10:26:02Z','Asia/Dhaka')).toContain('4:26');
    expect(zoneLabel('America/New_York',new Date('2026-12-05T10:00:00Z'))).toBe('New York time, EST');
  });
  it('falls back to the viewer zone for an invalid preference',()=>{
    expect(displayZone('Not/AZone')).toBe(Intl.DateTimeFormat().resolvedOptions().timeZone);
    expect(displayZone('Europe/London')).toBe('Europe/London');
  });
});
