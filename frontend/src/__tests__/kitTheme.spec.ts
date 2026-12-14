import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { COLOR_TOKENS, KIT_TOKENS } from '@jwill89/shared-components-vue/contrast'
import { describe, expect, it } from 'vitest'

/**
 * The custom properties one of src's stylesheets sets, by name, each with its value. Read
 * from disk, since Vitest hands a spec an empty string for any stylesheet it imports.
 */
function declared(file: string) {
  const css = readFileSync(resolve(process.cwd(), 'src', file), 'utf8')
  return new Map(
    [...css.matchAll(/^\s*(--[\w-]+):\s*([^;]+);/gm)].map(([, name = '', value = '']) => [
      name,
      value,
    ]),
  )
}

const theme = declared('kit-theme.css')
const palette = declared('tokens.css')

describe('the component kit’s theme', () => {
  it('sets every color the kit draws with', () => {
    expect(COLOR_TOKENS.filter((token) => !theme.has(`--kit-${token}`))).toEqual([])
  })

  it('sets no token the kit never reads', () => {
    const known = new Set(KIT_TOKENS.map((token) => `--kit-${token}`))

    expect([...theme.keys()].filter((name) => !known.has(name))).toEqual([])
  })

  it('takes every value from one of the gallery’s own tokens', () => {
    const own = [...theme].filter(([, value]) => {
      const token = /^var\((--[\w-]+)\)$/.exec(value)?.[1]
      return token === undefined || !palette.has(token)
    })

    expect(own).toEqual([])
  })
})
