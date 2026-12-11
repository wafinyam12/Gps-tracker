// Minimal DOM fixture for exercising the real combobox event handlers without a browser dependency.
class Element {
    constructor(tag, doc) {
        this.tagName = tag;
        this.ownerDocument = doc;
        this.children = [];
        this.dataset = {};
        this.attributes = new Map();
        this.listeners = new Map();
        this.className = '';
        this.hidden = false;
        this.disabled = false;
        this.classList = { toggle: (name, enabled) => {
            const names = new Set(this.className.split(' ').filter(Boolean));
            if (enabled) names.add(name); else names.delete(name);
            this.className = [...names].join(' ');
        } };
    }
    setAttribute(name, value) { this.attributes.set(name, String(value)); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    removeAttribute(name) { this.attributes.delete(name); }
    append(...children) { for (const child of children) { child.parentElement = this; this.children.push(child); } }
    replaceChildren() { this.children = []; }
    insertAdjacentElement(position, node) { this.parentElement.append(node); }
    closest(tag) { return this.tagName === tag ? this : this.parentElement?.closest(tag) ?? null; }
    contains(node) { return node === this || this.children.some(child => child.contains(node)); }
    querySelector(selector) { return selector === '[data-catalog-team]' ? this.ownerDocument.team : null; }
    get options() { return this.children; }
    get label() { return this.textContent; }
    get value() { return this._value ?? ''; }
    set value(value) { this._value = String(value); }
    get selectedOptions() { return this.options.filter(option => option.value === this.value); }
    addEventListener(type, listener) {
        const listeners = this.listeners.get(type) || [];
        listeners.push(listener);
        this.listeners.set(type, listeners);
    }
    dispatchEvent(event) { for (const listener of this.listeners.get(event.type) || []) listener(event); return !event.defaultPrevented; }
    focus() {
        if (this.ownerDocument.activeElement === this) return;
        this.ownerDocument.activeElement = this;
        this.dispatchEvent(new Event('focus'));
    }
    select() {}
    scrollIntoView() {}
    click() { this.dispatchEvent(new Event('click')); }
}

export function salesSelectFixture(options, value = '', teamId = '') {
    const doc = { createElement: tag => new Element(tag, doc) };
    const form = doc.createElement('form');
    const label = doc.createElement('label');
    const select = doc.createElement('select');
    select.setAttribute('aria-label', 'Sales yang diperbarui');
    doc.team = doc.createElement('select');
    doc.team.value = teamId;
    form.append(label);
    label.append(select);
    for (const data of options) {
        const option = doc.createElement('option');
        option.value = data.value;
        option.textContent = data.label;
        option.dataset.teamId = data.teamId;
        select.append(option);
    }
    select.value = value;
    return {
        select, form, doc,
        get wrapper() { return label.children[1]; },
        get input() { return this.wrapper.children[0]; },
        get list() { return this.wrapper.children[2]; },
        type(value) { this.input.value = value; this.input.dispatchEvent(new Event('input')); },
        key(key, { isComposing = false } = {}) {
            const event = new Event('keydown', { cancelable: true });
            Object.defineProperty(event, 'key', { value: key });
            Object.defineProperty(event, 'isComposing', { value: isComposing });
            this.input.dispatchEvent(event);
            return event;
        },
    };
}
