/**
 * What the server takes for an account, checked here before it is asked. A field's hint says the
 * rule, so its error only says to choose again.
 */
export const USERNAME_PATTERN = /^[A-Za-z0-9._-]{3,32}$/
export const USERNAME_RULE = '3 to 32 letters, digits, dots, dashes or underscores.'
export const USERNAME_REFUSED = 'Choose another username.'
export const MIN_PASSWORD = 8
export const PASSWORD_RULE = `At least ${String(MIN_PASSWORD)} characters.`
export const PASSWORD_REFUSED = 'Choose a longer password.'
