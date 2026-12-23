// Conditional fields: show a field only while an earlier answer matches.
// The server applies the same rules (App\Forms\FormSchema::visibility), so
// this script only keeps the page tidy; hidden answers are never stored.
const OPERATORS = {
    is: (type, values, expected) => values.some((v) => same(type, v, expected)),
    is_not: (type, values, expected) => !values.some((v) => same(type, v, expected)),
    answered: (type, values) => values.length > 0,
    not_answered: (type, values) => values.length === 0,
};

function same(type, value, expected) {
    if (type === 'number') {
        return value !== '' && !Number.isNaN(Number(value)) && Number(value) === Number(expected);
    }
    if (['single', 'multiple', 'dropdown'].includes(type)) {
        return value === expected;
    }
    return value.toLowerCase() === String(expected).trim().toLowerCase();
}

function answersFor(form, key) {
    const values = [];
    form.querySelectorAll(`[name="answers[${key}]"], [name="answers[${key}][]"]`).forEach((el) => {
        if (el.disabled) return;
        if (el.type === 'checkbox' || el.type === 'radio') {
            if (el.checked) values.push(el.value);
        } else if (el.value.trim() !== '') {
            values.push(el.value.trim());
        }
    });
    return values;
}

function apply(form) {
    const visible = {};
    form.querySelectorAll('[data-field]').forEach((wrapper) => {
        const key = wrapper.dataset.field;
        let show = true;
        if (wrapper.dataset.showIf) {
            const condition = JSON.parse(wrapper.dataset.showIf);
            const test = OPERATORS[condition.operator];
            show = Boolean(visible[condition.field]) && Boolean(test)
                && test(wrapper.dataset.sourceType || 'text', answersFor(form, condition.field), condition.value);
            wrapper.hidden = !show;
            wrapper.removeAttribute('data-start-hidden');
            wrapper.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = !show; });
        }
        visible[key] = show;
    });
}

export function initConditions() {
    document.documentElement.classList.add('js');
    document.querySelectorAll('form').forEach((form) => {
        if (!form.querySelector('[data-show-if]')) return;
        apply(form);
        form.addEventListener('input', () => apply(form));
        form.addEventListener('change', () => apply(form));
    });
}
