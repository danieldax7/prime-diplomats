
        </div>

        <footer class="admin-footer">
            <span>
                &copy; <?= date('Y') ?> PRIME DIPLOMATS.
                All rights reserved.
            </span>

            <span>Executive Protocol &amp; Leadership</span>
        </footer>

    </main>

</div>

<script src="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/admin.js?v=<?= htmlspecialchars((string) @filemtime(__DIR__ . '/../assets/admin.js')) ?>"></script>
<script src="<?= BASE_URL ?>/admin/assets/admin-theme-global.js?v=1.0"></script>
</body>
</html>
