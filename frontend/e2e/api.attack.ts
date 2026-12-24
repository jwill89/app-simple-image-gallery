import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import { attackApi } from '../../shared/test/e2e/api.js'
import { ADMIN, BACKEND_DIR, SAME_ORIGIN, SITE_URL } from './env.ts'

const api = `${SITE_URL}/api`

/** Signs in, or up, and gives the headers that carry the session. */
async function session(at: string, status: number, account: typeof ADMIN) {
  const answer = await fetch(`${api}${at}`, {
    method: 'POST',
    headers: { ...SAME_ORIGIN, 'Content-Type': 'application/json' },
    body: JSON.stringify(account),
  })
  expect(answer.status, `${at} as ${account.username}`).toBe(status)
  const cookies = answer.headers.getSetCookie().map((cookie) => cookie.split(';')[0])
  return { Cookie: cookies.join('; ') }
}

test('the API stands up to made-up requests', async () => {
  const problems = await attackApi({
    spec: join(BACKEND_DIR, 'openapi.json'),
    url: api,
    headers: SAME_ORIGIN,
    users: {
      visitor: {},
      ann: await session('/auth/register', 201, { ...ADMIN, username: 'ann' }),
      ben: await session('/auth/register', 201, { ...ADMIN, username: 'ben' }),
      admin: await session('/auth/login', 200, ADMIN),
    },
    peers: ['ann', 'ben'],
    cookies: { '__Host-gallery-session': 'gallery-session' },
    // Each sign-in moves the session to a new id, which ends the one it was asked in.
    endsSession: [
      'DELETE /auth/session',
      'POST /auth/register',
      'POST /auth/login',
      'POST /auth/passkey',
    ],
    leaveOut: {
      'PATCH /users/{userId}':
        'a new password signs the account out, and its role is what the run tells apart',
      'DELETE /users/{userId}': 'the accounts it would delete are the ones attacking',
    },
    allow: [
      {
        rule: 'not_a_server_error',
        operation: 'POST /media/{mediaId}/danbooru-tags',
        reason: 'the run has no Danbooru account, and the API says so with a 500',
      },
    ],
    seconds: 60,
    seed: Number(process.env.ATTACK_SEED ?? 1),
  })
  expect(problems).toEqual([])
})
