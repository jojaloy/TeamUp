/**
 * TeamUp – Main JavaScript
 */

// Auto-dismiss flash messages after 4 seconds
document.addEventListener('DOMContentLoaded', () => {
    const flash = document.querySelector('.flash');
    if (flash) {
        setTimeout(() => { flash.style.opacity = '0'; flash.style.transform = 'translateX(20px)';
            flash.style.transition = 'all 0.4s'; setTimeout(() => flash.remove(), 400); }, 4000);
    }

    // Highlight active nav link
    const links = document.querySelectorAll('.nav-link');
    links.forEach(link => {
        if (link.href === window.location.href) link.classList.add('active');
    });
});

// Open/close modals
function openModal(id) {
    const m = document.getElementById(id);
    if (m) m.classList.add('open');
}
function closeModal(id) {
    const m = document.getElementById(id);
    if (m) m.classList.remove('open');
}

// Close modal clicking outside
document.addEventListener('click', e => {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.classList.remove('open');
    }
});

// Confirm before destructive actions
function confirmAction(message) {
    return confirm(message || 'Are you sure?');
}

// Dynamic skill rows in edit profile
function addSkillRow() {
    const container = document.getElementById('skills-container');
    if (!container) return;
    const idx = container.querySelectorAll('.skill-row').length;
    const row = document.createElement('div');
    row.className = 'skill-row grid-3 gap-8 mb-8';
    row.innerHTML = `
        <input type="text"   name="skills[${idx}][name]"        placeholder="Skill name"  class="form-control" required>
        <select              name="skills[${idx}][proficiency]"  class="form-control">
            <option>Beginner</option><option>Intermediate</option>
            <option>Advanced</option><option>Expert</option>
        </select>
        <div class="flex gap-8">
            <input type="number" name="skills[${idx}][years]" placeholder="Yrs" class="form-control" min="0" max="20" step="0.5" value="1">
            <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.skill-row').remove()">✕</button>
        </div>`;
    container.appendChild(row);
}

// Preview avatar letter from name input
function updateAvatarPreview(input) {
    const el = document.getElementById('avatar-preview');
    if (el && input.value) el.textContent = input.value.charAt(0).toUpperCase();
}
