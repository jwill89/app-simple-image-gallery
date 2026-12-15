/**
 * Whether the arrow keys are spoken for where a key press landed: in a text box, a video's
 * controls, or a menu, list of options, set of choices or dialog the arrows move through. The
 * pages that turn on ArrowLeft and ArrowRight leave those presses alone.
 */
const TAKES_ARROWS = [
  'input',
  'textarea',
  'video',
  '[role="menu"]',
  '[role="listbox"]',
  '[role="radiogroup"]',
  '[role="tablist"]',
  '[role="dialog"]',
  '[role="alertdialog"]',
].join()

export function takesArrows(event: KeyboardEvent): boolean {
  return (
    event.defaultPrevented ||
    (event.target instanceof Element && event.target.closest(TAKES_ARROWS) !== null)
  )
}
