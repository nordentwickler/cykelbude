// Beitragsrechner in templates/_partials/forms/membership.twig: schlägt einen
// Monatsbeitrag als Anteil vom Netto-Einkommen vor. Rechnet nur im Browser,
// das Einkommen wird nie gesendet.
//
// Delegated on document, because Vue mounts on #app and replaces the DOM nodes
// that existed before it.

const MINIMUM = 10

// Whole euros, never below the minimum. No income, no suggestion.
export function suggestContribution(income, rate) {
    return income > 0 ? Math.max(MINIMUM, Math.round(income * rate)) : null
}

function update(calculator) {
    const income = Number(calculator.querySelector('[data-calculator-income]').value)
    const rate = Number(calculator.querySelector('[data-calculator-rate][aria-pressed="true"]').dataset.calculatorRate)
    const suggestion = suggestContribution(income, rate)

    calculator.querySelector('[data-calculator-result]').hidden = suggestion === null
    calculator.querySelector('[data-calculator-amount]').textContent = suggestion ?? ''
}

document.addEventListener('input', (event) => {
    if (event.target.matches?.('[data-calculator-income]')) {
        update(event.target.closest('[data-contribution-calculator]'))
    }
})

document.addEventListener('click', (event) => {
    const calculator = event.target.closest?.('[data-contribution-calculator]')
    if (!calculator) {
        return
    }

    const rate = event.target.closest('[data-calculator-rate]')
    if (rate) {
        for (const button of calculator.querySelectorAll('[data-calculator-rate]')) {
            button.setAttribute('aria-pressed', String(button === rate))
        }
        update(calculator)
    }

    // The suggestion is a monthly amount, so applying it also selects "monatlich".
    if (event.target.closest('[data-calculator-apply]')) {
        const form = calculator.closest('form')
        form.elements.amount.value = calculator.querySelector('[data-calculator-amount]').textContent
        form.querySelector('input[name="interval"][value="monatlich"]').checked = true
        form.elements.amount.focus()
    }
})
