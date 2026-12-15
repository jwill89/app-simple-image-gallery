import type { LocationQuery } from 'vue-router'

/** A whole number above 0 in the address, such as a page or an id; anything else is left out. */
export function positiveNumber(value: LocationQuery[string] | undefined): number | undefined {
  const number = Number(value)
  return Number.isInteger(number) && number > 0 ? number : undefined
}
