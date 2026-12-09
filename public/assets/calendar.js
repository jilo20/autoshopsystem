const calendarElement = document.querySelector('#shop-calendar');
const calendarError = document.querySelector('#calendar-error');

if (calendarElement && !window.FullCalendar) {
    calendarError.hidden = false;
}

if (calendarElement && window.FullCalendar) {
    const { opens, closes, days } = calendarElement.dataset;
    const compact = window.matchMedia('(max-width: 700px)').matches;
    const calendar = new FullCalendar.Calendar(calendarElement, {
        timeZone: 'Asia/Manila',
        initialView: 'dayGridMonth',
        firstDay: 1,
        nowIndicator: true,
        allDaySlot: false,
        scrollTime: opens,
        height: 'auto',
        views: {
            dayGridMonth: { displayEventTime: !compact, dayMaxEvents: 3 },
        },
        businessHours: {
            daysOfWeek: Array.from(days, day => Number(day) % 7),
            startTime: opens,
            endTime: closes,
        },
        headerToolbar: {
            start: 'prev,next today',
            center: 'title',
            end: compact ? 'dayGridMonth,listWeek' : 'dayGridMonth,timeGridWeek,listWeek',
        },
        events: 'index.php?calendar=1',
        eventSourceFailure() {
            calendarError.hidden = false;
        },
    });
    calendar.render();
}
