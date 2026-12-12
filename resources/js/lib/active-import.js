// --- The import in progress, kept in the browser so a page refresh finds it again ---
// activeImport.load() returns the saved { importId, fileName, format } or null.

const KEY = 'uco_active_import';

export const activeImport = {
    load() {
        const saved = localStorage.getItem(KEY);
        if (!saved) return null;

        try {
            const parsed = JSON.parse(saved);
            return parsed.importId ? parsed : null;
        } catch (e) {
            return null;
        }
    },

    save(importId, fileName, format) {
        localStorage.setItem(KEY, JSON.stringify({ importId, fileName, format }));
    },

    clear() {
        localStorage.removeItem(KEY);
    },
};
