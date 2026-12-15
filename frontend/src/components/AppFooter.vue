<script setup lang="ts">
const version = __APP_VERSION__
</script>

<template>
  <footer class="app-footer">
    <p>
      Programmed by <a href="https://www.mathdad.me" target="_blank">MathDad</a>. View project on
      <a href="https://github.com/jwill89/app-simple-image-gallery">GitHub</a>.<br />
      All images &copy; their respective creators. All characters in images &copy; their respective
      owners.
    </p>
    <nav class="app-footer-links" aria-label="About this site">
      <a href="/api/docs" target="_blank" rel="noopener">Gallery v{{ version }}</a>
      <router-link to="/privacy">Privacy</router-link>
      <router-link to="/accessibility">Accessibility</router-link>
    </nav>
  </footer>
</template>

<style scoped>
.app-footer {
  padding: var(--sp-4);
  border-top: 1px solid var(--border);
  background: var(--surface-1);
  color: var(--text-3);
  font-size: var(--t-sm);
  text-align: center;
}

.app-footer p {
  margin: 0;
}

.app-footer a {
  color: var(--text-2);
  text-decoration: underline;
  text-underline-offset: 2px;
}

.app-footer a:hover {
  color: var(--text-1);
}

/* The links stand on their own, so each is pressed over 44 px each way. */
.app-footer-links {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 0 var(--sp-4);
}

.app-footer-links a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.75rem;
  min-height: 2.75rem;
}
</style>
