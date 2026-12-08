const dateFormat = new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
    timeZone: "UTC",
    weekday: "long",
    year: "numeric",
    month: "long",
    day: "numeric",
});

export async function renderPersianPreview(url, container) {
    container.textContent = "در حال دریافت موعدها…";
    try {
        const response = await fetch(url, { headers: { Accept: "application/json" } });
        if (!response.ok) throw new Error("Could not load recurring dates.");
        const events = await response.json();
        if (events.length === 0) {
            container.textContent = "در این بازه موعدی وجود ندارد.";
            return;
        }
        const list = document.createElement("ol");
        list.className = "list-group list-group-numbered";
        for (const event of events) {
            const item = document.createElement("li");
            item.className = "list-group-item";
            item.textContent = dateFormat.format(new Date(event.start + "T12:00:00Z"));
            list.append(item);
        }
        container.replaceChildren(list);
    } catch {
        container.textContent = "زمان‌بندی بارگیری نشد. دوباره تلاش کنید.";
    }
}
