</main>
<footer class="site-footer">Marine Guard v1.0</footer>
<script>
(function () {
  const utcClock = document.getElementById('utc-clock');
  const jmClock = document.getElementById('jm-clock');
  if (!utcClock && !jmClock) return;

  const jamaicaFmt = new Intl.DateTimeFormat('en-JM', {
    timeZone: 'America/Jamaica',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
  });

  const renderClocks = () => {
    const now = new Date();
    if (utcClock) {
      utcClock.textContent = now.toISOString().slice(11, 19);
    }
    if (jmClock) {
      jmClock.textContent = jamaicaFmt.format(now);
    }
  };

  if (window.__marineGuardClockTimer) {
    clearInterval(window.__marineGuardClockTimer);
  }

  renderClocks();
  window.__marineGuardClockTimer = setInterval(renderClocks, 1000);

  window.addEventListener('pageshow', renderClocks);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) renderClocks();
  });
})();
</script>
</body>
</html>
