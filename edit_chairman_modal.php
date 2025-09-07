<?php if (isset($edit_chairman) && $edit_chairman): ?>
<div class="modal fade show" id="editChairmanModal" tabindex="-1" style="display:block; background:rgba(0,0,0,0.3);" aria-modal="true" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Chairman</h5>
                    <a href="manage_chairmen.php" class="btn-close"></a>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="chairman_id" value="<?= $edit_chairman['chairman_id'] ?>">
                    <div class="mb-3">
                        <label>Full Name</label>
                        <input name="full_name" class="form-control" value="<?= htmlspecialchars($edit_chairman['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Username</label>
                        <input name="username" class="form-control" value="<?= htmlspecialchars($edit_chairman['username']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input name="email" class="form-control" value="<?= htmlspecialchars($edit_chairman['email']) ?>">
                    </div>
                    <div class="mb-3">
                        <label>Phone</label>
                        <input name="phone" class="form-control" value="<?= htmlspecialchars($edit_chairman['phone']) ?>">
                    </div>
                    <div class="mb-3">
                        <label>Stage</label>
                        <select name="stage_id" class="form-select" required>
                            <?php foreach ($stages as $stage): ?>
                                <option value="<?= $stage['stage_id'] ?>" <?= $edit_chairman['stage_location'] == $stage['stage_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($stage['stage_name']) ?> (<?= htmlspecialchars($stage['location']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>Badge Number</label>
                        <input name="badge_number" class="form-control" value="<?= htmlspecialchars($edit_chairman['badge_number']) ?>" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="edit_chairman" class="btn btn-primary">Save Changes</button>
                    <a href="manage_chairmen.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.body.style.overflow = 'hidden';
</script>
<?php endif; ?>