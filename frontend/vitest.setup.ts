// Pin the timezone so any date-formatting assertions are deterministic
// regardless of the machine running the suite.
process.env.TZ = 'UTC'

// jsdom lays nothing out, so it has no ResizeObserver, which the kit's table asks for its width.
globalThis.ResizeObserver = class {
  observe() {}
  unobserve() {}
  disconnect() {}
}
