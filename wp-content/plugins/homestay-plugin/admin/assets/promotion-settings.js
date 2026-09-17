(() => {
    'use strict';

    const selector = document.getElementById('hb-promotion-branch');
    const template = document.getElementById('hb-promotion-rule-template');
    if (!selector || !template) {
        return;
    }

    const branches = Array.from(document.querySelectorAll('.hb-promotion-branch'));
    const showBranch = () => {
        branches.forEach((fieldset) => {
            fieldset.hidden = fieldset.dataset.branchId !== selector.value;
        });
    };
    const fieldName = (branchId, ruleId, field) =>
        `hotel_booking_branch_promotion_rules[${branchId}][${ruleId}][${field}]`;

    selector.addEventListener('change', showBranch);
    showBranch();

    document.addEventListener('click', (event) => {
        const add = event.target.closest('[data-add-promotion-rule]');
        if (add) {
            const fieldset = add.closest('.hb-promotion-branch');
            const tbody = fieldset.querySelector('[data-promotion-rules]');
            const branchId = fieldset.dataset.branchId;
            const ruleId = `new-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
            const fragment = template.content.cloneNode(true);
            fragment.querySelectorAll('[data-rule-field]').forEach((input) => {
                const field = input.dataset.ruleField;
                input.name = fieldName(branchId, ruleId, field);
            });
            tbody.appendChild(fragment);
            return;
        }

        const remove = event.target.closest('[data-remove-promotion-rule]');
        if (remove) {
            remove.closest('[data-promotion-rule]').remove();
        }
    });
})();
