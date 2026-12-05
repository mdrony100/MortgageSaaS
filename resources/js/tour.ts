// Steps for the first-login tour. Copy and order follow the Dec 2026 UI
// (two-column loan file page, Share in the header, notes on the files list, Advanced modal).
// A step highlights real elements marked with data-tour="…". If none are on the page,
// the card is shown in the middle of the screen instead.
//
// The "Ask about this file" step (more-assistant) highlights the sparkle button on the loan file page.

export type TourScreen = 'dashboard' | 'files' | 'file'

export type TourStep = {
  id: string
  kind: 'welcome' | 'spot' | 'choice'
  phase: 'core' | 'more'
  screen: TourScreen
  title: string
  body: string
  /** data-tour values to outline (the outline wraps all that are found). */
  targets?: string[]
  /** Used when none of `targets` are on the page. */
  fallback?: string[]
  /** <details> or step panels to open first (CSS selectors). Locked folds are left alone. */
  openDetails?: string[]
  /** The target lives in the side menu, so open it on small screens. */
  menu?: boolean
  hint?: string
  /** Show the "Don't show again" tick box on this card. */
  remember?: boolean
  /** Label for the main button (default "Next"). */
  last?: string
}

const t = (v: string) => `[data-tour="${v}"]`

export const STEPS: TourStep[] = [
  { id: 'welcome', kind: 'welcome', phase: 'core', screen: 'dashboard', remember: true,
    title: 'Welcome to Non-QM Doc AI',
    body: 'We help you check bank statements and appraisals. A person always makes the decision.' },
  { id: 'core-new-file', kind: 'spot', phase: 'core', screen: 'dashboard', targets: [t('new-file')],
    title: 'Start a loan file', body: 'Open one for the borrower, then add their documents.' },
  { id: 'core-documents', kind: 'spot', phase: 'core', screen: 'file', targets: [t('fold-1')], openDetails: [t('fold-1')],
    title: 'Add the documents', body: 'Drop bank statements or an appraisal here. Nothing is read until you start processing.' },
  { id: 'core-process', kind: 'spot', phase: 'core', screen: 'file', targets: [t('fold-2')], openDetails: [t('fold-2')],
    title: 'Process the file', body: 'When the details look right, start processing. You can leave this page while it runs.' },
  { id: 'core-review', kind: 'spot', phase: 'core', screen: 'file', targets: [t('fold-3')], openDetails: [t('fold-3')],
    title: 'Review what was flagged', body: 'A person checks each item, then exports the report. Nothing is approved automatically.' },
  { id: 'core-help', kind: 'spot', phase: 'core', screen: 'dashboard', targets: [t('nav-help'), t('tour-fab')], menu: true,
    title: 'Need a recap?', body: 'Open Help anytime, or tap the tour icon in the corner to walk through this again.' },

  { id: 'choice', kind: 'choice', phase: 'core', screen: 'dashboard', remember: true,
    title: "You've got the basics!\nWant to see more?", body: 'Take a quick look at the step menu, notes, sharing, and more.' },

  { id: 'more-numbers', kind: 'spot', phase: 'more', screen: 'dashboard', targets: [t('stats')],
    title: 'Your dashboard numbers', body: 'These counts show files, reviews, and flags across your company.' },
  { id: 'more-recent', kind: 'spot', phase: 'more', screen: 'dashboard', targets: [t('recent')], hint: 'Next: Loan files',
    title: 'Recent work', body: 'Latest documents and activity live here, so you can jump back in quickly.' },
  { id: 'more-find', kind: 'spot', phase: 'more', screen: 'files', targets: [t('file-search'), t('file-tabs'), t('file-table')],
    title: 'Find a loan file', body: 'Search by name, or filter by bank statements, appraisals, or rental income.' },
  { id: 'more-notes', kind: 'spot', phase: 'more', screen: 'files', targets: [t('file-notes')], hint: 'Next: Loan file page',
    title: 'Notes and audit history', body: 'Open a file’s notes and history from the Actions column. You can add a shared note there.' },
  { id: 'more-doc-tabs', kind: 'spot', phase: 'more', screen: 'file', targets: [t('doc-tabs')],
    title: 'Pick the document type', body: 'Switch between Bank statements, Appraisal, and Rental income on the same file.' },
  { id: 'more-share', kind: 'spot', phase: 'more', screen: 'file', targets: [t('share')],
    title: 'Share this file', body: 'Use the Share button next to Edit file to share this loan file with a teammate.' },
  { id: 'more-steps', kind: 'spot', phase: 'more', screen: 'file', targets: [t('steps')],
    title: 'The step menu', body: 'Use the left menu to open Documents, Process, or Review. Teal is current, green is done, grey is locked.' },
  { id: 'more-advanced', kind: 'spot', phase: 'more', screen: 'file', targets: [t('advanced')], fallback: [t('fold-2')], openDetails: [t('fold-2')],
    title: 'Advanced', body: 'On the Process step, open Advanced to see the scan history in a large window.' },
  { id: 'more-flags', kind: 'spot', phase: 'more', screen: 'file', targets: [t('flags')], fallback: [t('fold-3')], openDetails: [t('fold-3')],
    title: 'Review a flagged item', body: 'Open the source page, then Accept or Dismiss. A person makes the decision.' },
  { id: 'more-export', kind: 'spot', phase: 'more', screen: 'file', targets: [t('export')], fallback: [t('fold-3')], openDetails: [t('fold-3')],
    title: 'Export the report', body: 'Download PDF, Excel, or CSV when a report is ready. This is not a loan approval.' },
  { id: 'more-assistant', kind: 'spot', phase: 'more', screen: 'file', targets: [t('file-assistant')], hint: 'Next: Team and plan',
    title: 'Ask about this file', body: 'Tap the sparkle to ask questions about this loan file. Answers come only from this file, with sources.' },
  { id: 'more-team', kind: 'spot', phase: 'more', screen: 'dashboard',
    targets: [t('nav-guidelines'), t('nav-team'), t('nav-my-account'), t('nav-plan'), t('nav-support-tickets')], menu: true,
    title: 'Team, Plan, and Support', body: 'Invite colleagues, check page credits, read Guidelines, or open a support ticket.' },
  { id: 'more-done', kind: 'spot', phase: 'more', screen: 'dashboard', targets: [t('nav-help'), t('tour-fab')], menu: true, remember: true, last: 'Finish',
    title: "You're all set", body: 'Replay the tour anytime from the icon in the corner.' },
]

export const CORE_STEPS = STEPS.filter(s => s.phase === 'core' && s.kind !== 'choice')
export const MORE_STEPS = STEPS.filter(s => s.phase === 'more')
