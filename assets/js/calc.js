/*!
 * DJS-Wallstreet-Pro Post-Types - calc.js
 * Grundgeruest fuer Rechner ohne AngularJS. Die Rechnung steht im HTML, eigenes JavaScript
 * braucht ein einfacher Rechner nicht. Anleitung: docs/RECHNER.md
 *
 *   <div data-djs-calc>
 *     <input name="breite" type="number" value="10">
 *     <input name="hoehe" type="number" value="5">
 *     <output data-calc="breite * hoehe" data-digits="2" data-unit="mm²"></output>
 *   </div>
 *
 * Formeln werden von einem eigenen kleinen Parser gerechnet - ohne eval(), es laeuft also
 * nie Code aus dem Inhalt.
 */
(() => {
    "use strict";

    /* ------------------------------------------------------------------
     * Formeln: Zahlen, Namen, + - * / % ^, Vergleiche, && || !, a ? b : c, Funktionen
     * ---------------------------------------------------------------- */
    const FUNCTIONS = {
        abs: Math.abs,
        ceil: Math.ceil,
        floor: Math.floor,
        sqrt: Math.sqrt,
        exp: Math.exp,
        ln: Math.log,
        log: Math.log10,
        sin: Math.sin,
        cos: Math.cos,
        tan: Math.tan,
        min: Math.min,
        max: Math.max,
        pow: Math.pow,
        round: (value, digits = 0) => {
            const factor = 10 ** digits;
            return Math.round((value + Number.EPSILON) * factor) / factor;
        },
        if: (condition, yes, no) => (condition ? yes : no),
    };
    const CONSTANTS = { pi: Math.PI, e: Math.E };

    const TOKEN = /\s*(?:(\d+(?:\.\d+)?(?:e[+-]?\d+)?)|([A-Za-z_À-ɏ][\wÀ-ɏ]*)|(<=|>=|==|!=|&&|\|\||[-+*/%^()<>!?:,]))/iy;

    function tokenize(source) {
        const tokens = [];
        TOKEN.lastIndex = 0;
        while (TOKEN.lastIndex < source.length) {
            if (/^\s*$/.test(source.slice(TOKEN.lastIndex))) break;
            const at = TOKEN.lastIndex;
            const match = TOKEN.exec(source);
            if (!match) throw new Error('Unerwartetes Zeichen an Stelle ' + (at + 1) + ' in "' + source + '"');
            if (match[1] !== undefined) tokens.push({ type: "number", value: parseFloat(match[1]) });
            else if (match[2] !== undefined) tokens.push({ type: "name", value: match[2] });
            else tokens.push({ type: "op", value: match[3] });
        }
        return tokens;
    }

    // Uebersetzt eine Formel in eine Funktion (scope) => Zahl. Rekursiver Abstieg, Vorrang wie ueblich.
    function compile(source) {
        const tokens = tokenize(source);
        let pos = 0;
        const peek = (value) => tokens[pos] && tokens[pos].type === "op" && tokens[pos].value === value;
        const take = (value) => (peek(value) ? (pos += 1, true) : false);
        const expect = (value) => {
            if (!take(value)) throw new Error('"' + value + '" erwartet in "' + source + '"');
        };

        const binary = (next, table) => () => {
            let left = next();
            for (;;) {
                const token = tokens[pos];
                const op = token && token.type === "op" ? table[token.value] : null;
                if (!op) return left;
                pos += 1;
                const a = left;
                const b = next();
                left = (scope) => op(a(scope), b(scope));
            }
        };

        const primary = () => {
            const token = tokens[pos];
            if (!token) throw new Error('Formel endet zu frueh: "' + source + '"');
            pos += 1;
            if (token.type === "number") return () => token.value;
            if (token.type === "name") {
                const name = token.value;
                if (take("(")) {
                    const args = [];
                    if (!take(")")) {
                        do args.push(ternary());
                        while (take(","));
                        expect(")");
                    }
                    return (scope) => {
                        const fn = Object.hasOwn(scope.functions, name) ? scope.functions[name] : Object.hasOwn(FUNCTIONS, name.toLowerCase()) ? FUNCTIONS[name.toLowerCase()] : null;
                        if (!fn) throw new Error('Unbekannte Funktion "' + name + '"');
                        return Number(fn(...args.map((arg) => arg(scope))));
                    };
                }
                return (scope) => {
                    if (Object.hasOwn(scope.values, name)) return scope.values[name];
                    if (Object.hasOwn(CONSTANTS, name.toLowerCase())) return CONSTANTS[name.toLowerCase()];
                    throw new Error('Unbekannter Name "' + name + '"');
                };
            }
            if (token.value === "(") {
                const inner = ternary();
                expect(")");
                return inner;
            }
            throw new Error('Unerwartetes "' + token.value + '" in "' + source + '"');
        };
        const unary = () => {
            if (take("-")) {
                const value = unary();
                return (scope) => -value(scope);
            }
            if (take("+")) return unary();
            if (take("!")) {
                const value = unary();
                return (scope) => (value(scope) ? 0 : 1);
            }
            return power();
        };
        // Potenz bindet staerker als das Vorzeichen davor und ist rechtsassoziativ: -2^2 = -4, 2^3^2 = 2^9
        function power() {
            const base = primary();
            if (!take("^")) return base;
            const exponent = unary();
            return (scope) => base(scope) ** exponent(scope);
        }
        const product = binary(unary, { "*": (a, b) => a * b, "/": (a, b) => a / b, "%": (a, b) => a % b });
        const sum = binary(product, { "+": (a, b) => a + b, "-": (a, b) => a - b });
        const compare = binary(sum, { "<": (a, b) => +(a < b), ">": (a, b) => +(a > b), "<=": (a, b) => +(a <= b), ">=": (a, b) => +(a >= b) });
        const equal = binary(compare, { "==": (a, b) => +(a === b), "!=": (a, b) => +(a !== b) });
        const and = binary(equal, { "&&": (a, b) => +(!!a && !!b) });
        const or = binary(and, { "||": (a, b) => +(!!a || !!b) });
        function ternary() {
            const condition = or();
            if (!take("?")) return condition;
            const yes = ternary();
            expect(":");
            const no = ternary();
            return (scope) => (condition(scope) ? yes(scope) : no(scope));
        }

        const result = ternary();
        if (pos < tokens.length) throw new Error('Unerwartetes "' + tokens[pos].value + '" in "' + source + '"');
        return result;
    }

    /* ------------------------------------------------------------------
     * Rechner
     * ---------------------------------------------------------------- */
    const functions = {};
    const SHARE = "#calc&";
    const lang = document.documentElement.lang || undefined;

    // Eingabe -> Zahl. Textfelder lesen die Schreibweise der Seite (djs-number.js): "1,5" und "1.234,5" auf
    // Deutsch, "1.5" und "1,234.5" auf Englisch.
    function read(field) {
        if (field.type === "checkbox") return field.checked ? Number(field.value === "on" ? 1 : field.value) || 1 : 0;
        if (field.type === "radio") return null;
        const raw = String(field.value).trim();
        if (raw === "") return NaN;
        if (field.type === "number" || field.type === "range") return Number(raw);
        const text = window.djsNumber.normalize(raw);
        return /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test(text) ? Number(text) : NaN;
    }

    function format(value, element) {
        const digits = element.dataset.digits;
        if (element.hasAttribute("data-raw")) {
            // Fuer Befehle und Code: Punkt als Dezimaltrenner, keine Tausenderpunkte
            // Erst kaufmaennisch runden, dann auffuellen - toFixed allein rundet 117.085 zu 117.08
            return digits !== undefined ? FUNCTIONS.round(value, Number(digits)).toFixed(Number(digits)) : String(FUNCTIONS.round(value, 6));
        }
        const options = digits !== undefined ? { minimumFractionDigits: Number(digits), maximumFractionDigits: Number(digits) } : { maximumFractionDigits: 4 };
        return new Intl.NumberFormat(lang, options).format(value);
    }

    function setup(root) {
        const fields = Array.from(root.querySelectorAll("input[name], select[name], textarea[name]")).filter((field) => !field.closest("[data-calc-ignore]"));
        const outputs = Array.from(root.querySelectorAll("[data-calc]")).map((element) => {
            try {
                return { element, run: compile(element.dataset.calc) };
            } catch (error) {
                console.warn("[djs-calc]", error.message, element);
                return { element, run: null };
            }
        });
        if (!fields.length && !outputs.length) return;

        // Werte aus einem geteilten Link uebernehmen. Sie stehen hinter dem # (z. B. #calc&breite=10):
        // So erreichen sie den Server nie und kommen WordPress-eigenen Parametern (s, p, m ...) nicht ins Gehege.
        const params = new URLSearchParams(window.location.hash.startsWith(SHARE) ? window.location.hash.slice(SHARE.length) : "");
        let shared = false;
        fields.forEach((field) => {
            if (!params.has(field.name)) return;
            const value = params.get(field.name);
            if (field.type === "checkbox") field.checked = value !== "0" && value !== "";
            else if (field.type === "radio") field.checked = field.value === value;
            else field.value = value;
            shared = true;
        });
        if (shared) window.requestAnimationFrame(() => root.scrollIntoView({ block: "center" }));

        const update = () => {
            const values = {};
            fields.forEach((field) => {
                if (field.type === "radio") {
                    if (field.checked) values[field.name] = Number(field.value);
                    else if (!(field.name in values)) values[field.name] = NaN;
                    return;
                }
                values[field.name] = read(field);
            });
            const scope = { values, functions };
            outputs.forEach(({ element, run }) => {
                let value = NaN;
                if (run) {
                    try {
                        value = run(scope);
                    } catch (error) {
                        console.warn("[djs-calc]", error.message, element);
                    }
                }
                const ok = Number.isFinite(value);
                // Zwischenergebnis: steht den folgenden Formeln unter diesem Namen zur Verfuegung
                if (element.dataset.calcName) values[element.dataset.calcName] = ok ? value : NaN;
                if (element.hasAttribute("data-calc-hidden")) return;
                const text = ok ? format(value, element) + (element.dataset.unit ? " " + element.dataset.unit : "") : element.dataset.empty || "–";
                if (element.tagName === "INPUT") element.value = ok ? text : "";
                else element.textContent = text;
                element.classList.toggle("is-empty", !ok);
            });
            root.dispatchEvent(new CustomEvent("djs-calc:update", { bubbles: true, detail: { values } }));
        };

        const flash = (button, ok) => {
            const label = button.dataset.label ?? (button.dataset.label = button.textContent);
            button.textContent = ok ? button.dataset.done || "✓ " + label : button.dataset.failed || label;
            window.clearTimeout(button.flashTimer);
            button.flashTimer = window.setTimeout(() => (button.textContent = label), 1600);
        };
        const copy = (text, button) => {
            if (!navigator.clipboard) return flash(button, false);
            navigator.clipboard.writeText(text).then(
                () => flash(button, true),
                () => flash(button, false),
            );
        };

        root.addEventListener("click", (event) => {
            const button = event.target.closest("[data-calc-copy], [data-calc-share]");
            if (!button || !root.contains(button)) return;
            event.preventDefault();
            if (button.hasAttribute("data-calc-share")) {
                // Adresse dieser Seite mit den aktuellen Eingaben
                const values = new URLSearchParams();
                fields.forEach((field) => {
                    if (field.type === "radio" && !field.checked) return;
                    values.set(field.name, field.type === "checkbox" ? (field.checked ? "1" : "0") : field.value);
                });
                copy(window.location.href.split("#")[0] + SHARE + values.toString(), button);
                return;
            }
            // data-calc-copy="#id" kopiert dieses Element, ohne Angabe das Ergebnis davor
            const selector = button.dataset.calcCopy;
            let target = selector ? root.querySelector(selector) || document.querySelector(selector) : null;
            if (!selector) {
                const all = Array.from(root.querySelectorAll("[data-calc]:not([data-calc-hidden]), [data-calc-copy]"));
                target = all.slice(0, all.indexOf(button)).reverse().find((element) => element.hasAttribute("data-calc")) || null;
            }
            if (target) copy((target.value ?? target.innerText ?? target.textContent).trim(), button);
        });

        root.addEventListener("input", update);
        root.addEventListener("change", update);
        root.addEventListener("reset", () => window.setTimeout(update));
        root.classList.add("is-ready");
        update();
    }

    // Eigene Funktionen fuer Formeln: djsCalc.fn("steigung", (a, b) => ...). Danach neu rechnen lassen.
    window.djsCalc = {
        fn(name, callback) {
            functions[name] = callback;
            document.querySelectorAll("[data-djs-calc].is-ready").forEach((root) => root.dispatchEvent(new Event("change")));
        },
        compile,
        setup,
    };

    const init = () => document.querySelectorAll("[data-djs-calc]:not(.is-ready)").forEach(setup);
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
    else init();
})();
