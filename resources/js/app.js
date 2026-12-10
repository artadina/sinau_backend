import './bootstrap';
import {
    ArrowRight,
    BarChart3,
    Bell,
    BookOpen,
    BookOpenCheck,
    Check,
    ClipboardCheck,
    ClipboardList,
    CircleHelp,
    Download,
    Eye,
    EyeOff,
    KeyRound,
    LayoutDashboard,
    LockKeyhole,
    LogOut,
    Mail,
    Menu,
    MessageSquare,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    Users,
    X,
    createIcons,
} from 'lucide';

createIcons({
    icons: {
        ArrowRight,
        BarChart3,
        Bell,
        BookOpen,
        BookOpenCheck,
        Check,
        ClipboardCheck,
        ClipboardList,
        CircleHelp,
        Download,
        Eye,
        EyeOff,
        KeyRound,
        LayoutDashboard,
        LockKeyhole,
        LogOut,
        Mail,
        Menu,
        MessageSquare,
        Search,
        ShieldCheck,
        SlidersHorizontal,
        Users,
        X,
    },
});

document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.togglePassword);
        const isPassword = input.type === 'password';

        input.type = isPassword ? 'text' : 'password';
        button.innerHTML = `<i data-lucide="${isPassword ? 'eye-off' : 'eye'}" class="h-4 w-4"></i>`;
        createIcons({ icons: { Eye, EyeOff } });
    });
});

const sidebar = document.getElementById('admin-sidebar');
const sidebarBackdrop = document.getElementById('sidebar-backdrop');

function closeSidebar() {
    sidebar?.classList.add('-translate-x-full');
    sidebarBackdrop?.classList.add('hidden');
}

document.getElementById('sidebar-open')?.addEventListener('click', () => {
    sidebar?.classList.remove('-translate-x-full');
    sidebarBackdrop?.classList.remove('hidden');
});

document.getElementById('sidebar-close')?.addEventListener('click', closeSidebar);
sidebarBackdrop?.addEventListener('click', closeSidebar);

document.querySelectorAll('[data-near-publication-warning="true"]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const proceed = window.confirm(
            'Tanggal tayang sangat dekat. Review membutuhkan waktu hingga 3 hari kerja, sehingga modul mungkin belum tayang tepat waktu. Lanjutkan pengajuan?',
        );
        if (!proceed) event.preventDefault();
    });
});

if (document.querySelector('[data-material-editor]')) {
    import('./material-editor').then(({ initializeMaterialEditors }) => initializeMaterialEditors());
}

if (document.querySelector('[data-question-rich-editor]')) {
    import('./question-text-editor').then(({ initializeQuestionTextEditors }) => initializeQuestionTextEditors());
}

if (document.querySelector('[data-question-bank]') || document.querySelector('[data-question-import-page]') || document.querySelector('[data-question-format-form]')) {
    import('./question-bank').then(({ initializeQuestionBank, initializeQuestionImportPage, initializeQuestionFormatForms }) => {
        initializeQuestionBank();
        initializeQuestionImportPage();
        initializeQuestionFormatForms();
    });
}
