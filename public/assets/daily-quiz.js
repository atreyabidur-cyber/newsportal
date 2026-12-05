(() => {
  const quiz = document.querySelector('.daily-quiz');
  if (!quiz) return;

  const questions = [
    { question: 'नेपालको राजधानी कुन हो?', options: ['पोखरा', 'काठमाडौं', 'विराटनगर', 'जनकपुर'], answer: 1 },
    { question: 'नेपालको राष्ट्रिय फूल कुन हो?', options: ['कमल', 'सुनाखरी', 'लालीगुराँस', 'गुराँस'], answer: 2 },
    { question: 'सगरमाथा कुन जिल्लामा पर्छ?', options: ['मुस्ताङ', 'सोलुखुम्बु', 'मनाङ', 'डोल्पा'], answer: 1 },
    { question: 'नेपालको सबैभन्दा ठूलो ताल कुन हो?', options: ['फेवा ताल', 'बेगनास ताल', 'रारा ताल', 'तिलिचो ताल'], answer: 2 },
    { question: 'नेपालको संविधान दिवस कहिले मनाइन्छ?', options: ['असोज ३', 'जेठ १५', 'फागुन ७', 'माघ १६'], answer: 0 }
  ];

  const day = quiz.dataset.day;
  const [year, month, date] = day.split('-').map(Number);
  const dayNumber = Math.floor(Date.UTC(year, month - 1, date) / 86400000);
  const question = questions[((dayNumber % questions.length) + questions.length) % questions.length];
  const questionNode = document.getElementById('daily-quiz-question');
  const optionsNode = document.getElementById('daily-quiz-options');
  const resultNode = document.getElementById('daily-quiz-result');
  const retryButton = document.getElementById('daily-quiz-retry');
  const storageKey = `nishkarsha-quiz-${day}`;
  questionNode.textContent = question.question;

  let saved = null;
  try { saved = JSON.parse(localStorage.getItem(storageKey) || 'null'); } catch (_) {}

  question.options.forEach((option, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'daily-quiz-option';
    button.textContent = `${['क', 'ख', 'ग', 'घ'][index]}. ${option}`;
    button.addEventListener('click', () => {
      if (optionsNode.dataset.answered === 'true') return;
      showAnswer(index, true);
    });
    optionsNode.append(button);
  });

  function showAnswer(selected, persist) {
    optionsNode.dataset.answered = 'true';
    [...optionsNode.children].forEach((button, index) => {
      button.disabled = true;
      if (index === question.answer) button.classList.add('is-correct');
      if (index === selected && selected !== question.answer) button.classList.add('is-wrong');
    });
    const correct = selected === question.answer;
    resultNode.textContent = `${correct ? 'ठीक उत्तर! 🎉' : `यो उत्तर मिलेन। सही उत्तर: ${question.options[question.answer]}.`} आजको उत्तर दर्ता भयो। भोलि फेरि उत्तर दिनुहोला।`;
    resultNode.classList.toggle('is-right', correct);
    resultNode.classList.toggle('is-wrong', !correct);
    retryButton.hidden = false;
    if (persist) {
      try { localStorage.setItem(storageKey, JSON.stringify({ selected })); } catch (_) {}
    }
  }

  retryButton.addEventListener('click', () => {
    try { localStorage.removeItem(storageKey); } catch (_) {}
    optionsNode.dataset.answered = 'false';
    [...optionsNode.children].forEach(button => {
      button.disabled = false;
      button.classList.remove('is-correct', 'is-wrong');
    });
    resultNode.textContent = 'फेरि उत्तर छान्नुहोस्।';
    resultNode.classList.remove('is-right', 'is-wrong');
    retryButton.hidden = true;
    optionsNode.querySelector('button')?.focus();
  });

  if (saved && Number.isInteger(saved.selected)) showAnswer(saved.selected, false);
})();
