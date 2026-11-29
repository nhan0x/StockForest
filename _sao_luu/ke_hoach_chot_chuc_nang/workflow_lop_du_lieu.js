export const meta = {
  name: 'stockforest-shared-store',
  description: 'Build the shared session-backed sample store, then adversarially review and fix it',
  phases: [{ title: 'Build store' }, { title: 'Break and fix' }],
}

const F = '/private/tmp/claude-501/-Users-nguyenluke-Documents-StockForest/c0b2448d-6559-413f-960b-ca6f20acda2b/scratchpad/final'
const READ = `Read ${F}/SPEC.md completely first; its hard rules are binding. Then read ${F}/gaps.json (especially shared_store_proposal, state_map, sample_data_inconsistencies) and the current code under /Users/nguyenluke/Documents/StockForest/mockup/app and tests.`

const SCHEMA = { type: 'object', properties: {
  files: { type: 'array', items: { type: 'string' } },
  tests: { type: 'string', description: 'exact command and result' },
  deviations_from_spec: { type: 'array', items: { type: 'string' } },
  notes_for_page_builders: { type: 'string' },
}, required: ['files', 'tests', 'deviations_from_spec', 'notes_for_page_builders'] }

phase('Build store')
const built = await agent(`${READ}

You are building ONLY the foundation: the shared store under mockup/app/Support/Kho/ plus its seed data classes, the permission table, the sample clock, history logging, lang/vi/validation.php (Vietnamese validation messages and attribute names), and a thorough tests/Feature/KhoTest.php for the invariants in the SPEC that belong to the store.
Do NOT edit any Filament page, widget, view, route or the existing test file: other builders will rewire pages next. Keep DuLieuMau's existing public methods working so the current pages and the current 22 tests still pass; add new seed classes instead of changing old behaviour.
Design the read methods around what the screens need, so page builders do not have to add business logic to pages: sessions/day views, daily stats matrix, tracking codes with filters and counts per channel, reconciliation per day, ledger filtering with pagination support, current stock, proposals with visibility per user, counting rounds (draft per user and area, submissions, recounts, movements, variance rows, summary, close conditions with the fixing target), returns parcels, inspections and complaint cases, monthly report tables, history, products, combos, accounts, Home page task list per user.
Sample data must be rich enough that every screen looks full and coherent, deterministic, and internally consistent (write tests that assert the consistency, including no negative back-calculated opening stock). All invented; no customer data.
Finally write ${F}/API.md: for each class, every public method with signature, return shape (array keys), what it refuses and with which message, and which session data it touches. Page builders will rely on this file, so it must match the code exactly.
Run the new tests and the existing ones and make them pass; run vendor/bin/pint on your files.`,
  { label: 'build:store', phase: 'Build store', effort: 'high', schema: SCHEMA })

phase('Break and fix')
const reviewed = await agent(`${READ} Then read ${F}/API.md.

A builder just created the shared store (builder report: ${JSON.stringify(built)}). Your job is to BREAK it, then fix what you break. Write adversarial tests first and run them: day lock bypasses through any write path (including indirect ones such as supplements, pasted codes, ledger back-dating, proposal approval, returns inspection, excel correction, undo), double confirmation, double inspection, self-approval, blind-count leaks through any read method used by staff, stock invariants across confirm/undo/correct/approve/inspect/transfer, negative opening stock, report closing balance vs live stock for every product, the 25/11 snapshot staying frozen, recount override and movement arithmetic, combo split, session values that are not JSON-safe (round-trip the whole root through json_encode/json_decode and compare), seed contradictions between screens (counts of orders, units, codes, parcels, cases), product rename/deactivate/add effects, and permission table versus actual enforcement. Fix real defects in app/Support/Kho and keep API.md exactly in sync. Do not edit Filament pages. All tests (old and new) must pass; run pint.
Report what you broke and fixed in deviations_from_spec (prefix each fixed defect with "FIXED:", unresolved ones with "OPEN:").`,
  { label: 'review:store', phase: 'Break and fix', effort: 'high', schema: SCHEMA })

return { built, reviewed }
