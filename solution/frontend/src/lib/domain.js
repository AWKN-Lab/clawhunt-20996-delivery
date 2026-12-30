
export const TRANSITIONS={reserved:['checked_in','cancelled'],checked_in:['checked_out'],checked_out:[],cancelled:[]};
export function canTransition(f,t){return (TRANSITIONS[f]||[]).includes(t);}
export function calendarFree(capacity,used){return Math.max(0,capacity-used);}
export function extendCents(priceCents,nights){if(nights<1||nights>30)throw new Error('E_RANGE');return priceCents*nights;}
export function settleCents(nights,priceCents){return nights*priceCents;} // 晚数含续住，结算按总晚数房费，不重复计续住增量
