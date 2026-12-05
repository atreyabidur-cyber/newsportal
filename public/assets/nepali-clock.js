(() => {
  const clock = document.getElementById('nepali-clock');
  const period = document.getElementById('nepali-period');
  if (!clock || !period) return;
  const timeFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kathmandu', hour: '2-digit', minute: '2-digit', hourCycle: 'h12'
  });
  const hourFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kathmandu', hour: '2-digit', hourCycle: 'h23'
  });
  const nepaliDigits = value => value.replace(/[0-9]/g, digit => '०१२३४५६७८९'[Number(digit)]);
  const update = () => {
    const now = new Date();
    const parts = Object.fromEntries(timeFormatter.formatToParts(now).map(part => [part.type, part.value]));
    const hour = Number(hourFormatter.format(now));
    clock.textContent = nepaliDigits(`${parts.hour}:${parts.minute}`);
    period.textContent = hour < 12 ? 'बिहान' : hour < 16 ? 'दिउँसो' : hour < 19 ? 'साँझ' : 'राति';
  };
  update();
  window.setInterval(update, 15000);
})();
