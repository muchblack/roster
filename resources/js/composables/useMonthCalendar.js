import { computed } from 'vue';

const pad = (value) => String(value).padStart(2, '0');

export const weekdays = ['日', '一', '二', '三', '四', '五', '六'];

export function useMonthCalendar(month, shifts) {
    const days = computed(() => {
        const [year, currentMonth] = month.value.split('-').map(Number);
        const first = new Date(year, currentMonth - 1, 1);
        const lastDate = new Date(year, currentMonth, 0).getDate();
        const blanks = Array.from({ length: first.getDay() }, (_, index) => ({ key: `blank-${index}` }));
        const dates = Array.from({ length: lastDate }, (_, index) => {
            const day = index + 1;

            return {
                key: `${month.value}-${pad(day)}`,
                day,
                date: `${month.value}-${pad(day)}`,
            };
        });

        return [...blanks, ...dates];
    });

    const shiftsByDateSlot = computed(() => shifts.value.reduce((groups, shift) => {
        const key = `${shift.date}-${shift.slot}`;
        groups[key] = groups[key] || [];
        groups[key].push(shift);

        return groups;
    }, {}));

    const shiftsFor = (date, slot) => shiftsByDateSlot.value[`${date}-${slot}`] || [];

    return { days, shiftsFor };
}
