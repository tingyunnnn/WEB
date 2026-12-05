<?php if (!defined('TB_ADMIN_ENTRY')) { http_response_code(404); exit; } ?>
</main>
<?php if (!($publicPage ?? false)): ?>
<button type="button" id="admin-back-to-top" class="admin-back-to-top" aria-label="Back to top" title="Back to top" hidden>
  <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"/></svg>
</button>
<footer class="site-footer"><span>TideBites · Menu administration</span><span>Catch a Wave of Flavor!</span></footer>
<?php endif; ?>
</body>
</html>
