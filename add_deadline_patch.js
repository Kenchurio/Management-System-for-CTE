/**
 * PATCH for add_deadline.php
 * ============================================================
 * WHAT CHANGES:
 *   1. Remove the "Select Strategic Activity" <select> dropdown
 *      from both the "Add to Library" form and the edit modal.
 *   2. Replace the SA colored badge with one auto-derived from
 *      IPCR_REQUIREMENT_MAP (sent back in the JSON response from
 *      add_requirement_to_library.php).
 *   3. Keep weight/category stored server-side only — never user-editable.
 * ============================================================
 *
 * FIND & REMOVE in add_deadline.php:
 */

// ── REMOVE: the category <select> in "Add to Library" form ────────────────
// Lines that look like:
//   <option value="">— Select Strategic Activity —</option>
//   <option value="SA1_instructional_materials" ...>SA1: Instructional Materials (10%)</option>
//   <option value="SA2_classroom_instruction" ...>SA2: Classroom Instruction (10%)</option>
//   <option value="SA4_assessment" ...>SA4: Assessment Activities (10%)</option>
//
// DELETE all of:
//   <select id="new-req-category" ...> ... </select>
//
// Also REMOVE the JS validation that blocks save if no category selected:
//   if (!category) { alert('Please select a Strategic Activity category'); return; }
//
// And REMOVE the line that reads category from the select:
//   const catSel = document.getElementById('new-req-category');
//   const category = catSel.value || null;
//   const weight   = category ? (CATEGORY_WEIGHTS[category] || null) : null;

// ── REPLACE with: auto-display of SA from server response ─────────────────
// In the renderLibraryItem() JS function, derive the label from the
// sa_key returned by the server, like this:

const SA_DISPLAY = {
    'SA1a': { label: 'SA1a', color: '#3b82f6', title: 'Syllabus Preparation' },
    'SA1b': { label: 'SA1b', color: '#2563eb', title: 'IM / Teaching Guides' },
    'SA2a': { label: 'SA2a', color: '#8b5cf6', title: 'LMS / Profile' },
    'SA4a': { label: 'SA4a', color: '#f59e0b', title: 'Exam Preparation' },
    'SA4b': { label: 'SA4b', color: '#d97706', title: 'Table of Specification' },
    'SA4c': { label: 'SA4c', color: '#b45309', title: 'Item Analysis' },
    'SA4d': { label: 'SA4d', color: '#92400e', title: 'Grade Sheets / Projects' },
    'SA5a': { label: 'SA5a', color: '#10b981', title: 'Flag Raising' },
};

function renderLibraryItem(item) {
    // item.sa_key is returned from the server (e.g. "SA1a")
    const saInfo = item.sa_key ? SA_DISPLAY[item.sa_key] : null;
    const badge  = saInfo
        ? `<span class="sa-badge" style="background:${saInfo.color};color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;margin-left:8px;" title="${saInfo.title}">${saInfo.label}</span>`
        : `<span class="sa-badge" style="background:#94a3b8;color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;">Unset</span>`;

    return `
        <div class="library-item" draggable="true"
             data-id="${item.id}"
             data-name="${escapeAttr(item.requirement_name)}"
             data-sa-key="${escapeAttr(item.sa_key || '')}"
             data-weight="${item.weight || ''}">
            <span class="drag-handle">≡</span>
            <span class="item-name">${escapeHtml(item.requirement_name)}</span>
            ${badge}
        </div>`;
}

// ── ALSO UPDATE: the POST to add_requirement_to_library.php ──────────────
// Remove appending category/weight to the FormData — server handles it:
//
// REMOVE these lines:
//   formData.append('category', category);
//   formData.append('weight', weight);      // if present
//
// The server will auto-resolve category and weight from the requirement name.

// ── ALSO UPDATE: edit requirement modal ──────────────────────────────────
// REMOVE the category <select> from the edit modal entirely.
// SA is fixed once a requirement is named — it cannot be changed by the user.
// Show the SA badge read-only in the edit modal instead:
//
//   <p style="margin:0 0 16px;color:#64748b;font-size:13px;">
//     Strategic Activity: <strong>${saInfo ? saInfo.label + ' — ' + saInfo.title : 'Not mapped'}</strong>
//   </p>

/*
 * SERVER-SIDE (add_requirement_to_library.php) already handles this — see
 * the redesigned file in this package. No category POST param needed.
 */
