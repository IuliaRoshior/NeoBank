'use strict';

// Клиентская подсказка. Серверные проверки находятся в PHP и обязательны.
const transactionForm = document.querySelector('[data-transaction-form]');
if (transactionForm) {
  const typeSelect = transactionForm.querySelector('[data-type-select]');
  const recipient = transactionForm.querySelector('[data-recipient]');
  const updateRecipientField = () => {
    const isTransfer = typeSelect.value === 'TRANSFER';
    recipient.required = isTransfer;
    recipient.closest('.recipient-field').hidden = !isTransfer;
    if (!isTransfer) recipient.value = '';
  };
  typeSelect.addEventListener('change', updateRecipientField);
  updateRecipientField();
}
