import { describe, expect, it } from 'vitest'
import { STEPS, CORE_STEPS, MORE_STEPS } from '../../resources/js/tour'

describe('first-login tour steps', () => {
  it('has 6 core steps, one choice screen, then 13 extra steps, in that order', () => {
    expect(CORE_STEPS).toHaveLength(6)
    expect(MORE_STEPS).toHaveLength(13)
    expect(STEPS.filter(s => s.kind === 'choice')).toHaveLength(1)
    const order = STEPS.map(s => s.phase + ':' + s.kind)
    expect(order.slice(0, 6).every(x => x.startsWith('core:'))).toBe(true)
    expect(order[6]).toBe('core:choice')
    expect(order.slice(7).every(x => x === 'more:spot')).toBe(true)
  })

  it('starts with the welcome card and ends with Finish', () => {
    expect(STEPS[0].kind).toBe('welcome')
    expect(STEPS[STEPS.length - 1].last).toBe('Finish')
  })

  it('every spotlight step has something to point at, and short plain text', () => {
    for (const s of STEPS.filter(x => x.kind === 'spot')) {
      expect(s.targets?.length, s.id).toBeGreaterThan(0)
      expect(s.title.length, s.id).toBeLessThan(40)
      expect(s.body.length, s.id).toBeLessThan(120)
    }
  })

  it('only the welcome, choice and last cards offer "Don\'t show again"', () => {
    expect(STEPS.filter(s => s.remember).map(s => s.id)).toEqual(['welcome', 'choice', 'more-done'])
  })

  it('step ids are unique', () => {
    expect(new Set(STEPS.map(s => s.id)).size).toBe(STEPS.length)
  })
})

  it('covers the new loan file UI: step menu, Share, notes icon, Advanced, and the file assistant', () => {
    const byId = Object.fromEntries(STEPS.map(s => [s.id, s]))
    expect(byId['more-steps'].targets).toEqual(['[data-tour="steps"]'])
    expect(byId['more-steps'].title).toBe('The step menu')
    expect(byId['more-share'].targets).toEqual(['[data-tour="share"]'])
    expect(byId['more-notes'].targets).toEqual(['[data-tour="file-notes"]'])
    expect(byId['more-advanced'].targets).toEqual(['[data-tour="advanced"]'])
    expect(byId['more-advanced'].openDetails).toEqual(['[data-tour="fold-2"]'])
    expect(byId['more-assistant'].targets).toEqual(['[data-tour="file-assistant"]'])
    expect(byId['more-assistant'].screen).toBe('file')
    expect(STEPS.some(s => (s.targets || []).includes('[data-tour="notes"]'))).toBe(false)
  })
