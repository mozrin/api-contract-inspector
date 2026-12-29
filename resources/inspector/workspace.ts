import './workspace.css';
import '../../assets/logo.png';

const select = <T extends HTMLElement = HTMLElement>(id: string) => document.getElementById(id) as T;
function initialize() {
    const form = select<HTMLFormElement>('compare');
    const sides = ['baseline', 'candidate'];
    const notice = select('notice');
    const results = select('results');
    const theme = select<HTMLButtonElement>('theme');
    const language = select<HTMLDetailsElement>('language');
    let pending: AbortController | undefined;

    function applyTheme(dark: boolean) {
        document.documentElement.classList.toggle('dark', dark);
        theme.textContent = dark ? '☀' : '☾';
        theme.setAttribute('aria-label', (dark ? theme.dataset.light : theme.dataset.dark)!);
    }

    applyTheme(localStorage.getItem('theme') === 'dark');
    theme.onclick = () => {
        const dark = !document.documentElement.classList.contains('dark');
        applyTheme(dark);
        localStorage.setItem('theme', dark ? 'dark' : 'light');
    };

    function resetResults() {
        pending?.abort();
        results.replaceChildren();
        notice.textContent = '';
        for (const side of sides) select(side + '-error').textContent = '';
    }

    for (const side of sides) {
        const editor = select<HTMLTextAreaElement>(side);
        const upload = select<HTMLInputElement>(side + '-file');
        editor.oninput = resetResults;
        upload.onchange = async () => {
            const file = upload.files?.[0];
            if (!file) return;
            upload.value = '';
            if (file.size > 524288) {
                select(side + '-error').textContent = notice.dataset.large!;
                return;
            }
            try {
                const content = new TextDecoder('utf-8', {fatal: true}).decode(await file.arrayBuffer());
                resetResults();
                editor.value = content;
                editor.focus();
            } catch {
                select(side + '-error').textContent = notice.dataset.error!;
            }
        };
    }

    select('sample').onclick = () => {
        resetResults();
        for (const side of sides) {
            select<HTMLTextAreaElement>(side).value = select<HTMLTemplateElement>(side + '-sample').content.textContent!;
        }
        form.requestSubmit();
    };

    form.onsubmit = async event => {
        event.preventDefault();
        resetResults();
        if (sides.some(side => new TextEncoder().encode(select<HTMLTextAreaElement>(side).value).length > 524288)) {
            notice.textContent = notice.dataset.large!;
            return;
        }
        const controller = new AbortController();
        pending = controller;
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), signal: controller.signal });
            if (!response.ok && response.status !== 422) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (controller.signal.aborted) return;
            results.replaceChildren(...page.getElementById('results')!.childNodes);
            for (const side of sides) {
                const error = side + '-error';
                select(error).textContent = page.getElementById(error)!.textContent;
            }
            document.getElementById('verdict')?.focus();
        } catch {
            if (!controller.signal.aborted) notice.textContent = notice.dataset.error!;
        } finally {
            if (pending === controller) form.removeAttribute('aria-busy');
        }
    };

    results.onchange = () => {
        const endpoint = select<HTMLSelectElement>('endpoint').value;
        const severity = select<HTMLSelectElement>('severity').value;
        let visible = 0;
        for (const item of results.querySelectorAll<HTMLElement>('article')) {
            item.hidden = Boolean((endpoint && item.dataset.endpoint !== endpoint) || (severity && item.dataset.severity !== severity));
            if (!item.hidden) visible++;
        }
        select('empty').hidden = visible !== 0;
    };

    results.onclick = event => {
        const button = (event.target as HTMLElement).closest<HTMLElement>('[data-download]');
        if (!button) return;
        const name = button.dataset.download!;
        const source = select(name);
        const content = source instanceof HTMLTemplateElement ? source.content.textContent : source.textContent;
        const blob = new Blob([content!], { type: name.endsWith('.json') ? 'application/json' : 'text/plain' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    };

    language.onclick = event => {
        const link = (event.target as HTMLElement).closest<HTMLAnchorElement>('[data-lang]');
        if (!link) return;
        event.preventDefault();
        language.open = false;
        const next = new URL(link.href);
        const compared = !!document.getElementById('verdict');
        const data = new FormData(form);
        const target = compared ? new URL(form.action) : next;
        target.search = next.search;
        fetch(target, compared ? { method: 'POST', body: data } : {}).then(async response => {
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!page.getElementById('compare')) throw new Error();
            for (const side of sides) {
                const editor = page.getElementById(side) as HTMLTextAreaElement;
                editor.value = select<HTMLTextAreaElement>(side).value;
            }
            history.replaceState(null, '', next.href);
            document.documentElement.lang = page.documentElement.lang;
            document.documentElement.dir = page.documentElement.dir;
            document.body.replaceChildren(...page.body.childNodes);
            initialize();
            select('language').querySelector('summary')!.focus();
        }).catch(() => notice.textContent = notice.dataset.error!);
    };

    document.onkeydown = event => {
        if (event.key === 'Escape' && language.open) {
            language.open = false;
            language.querySelector('summary')!.focus();
        }
    };
    document.onclick = event => {
        if (!language.contains(event.target as Node)) language.open = false;
    };
}

initialize();
