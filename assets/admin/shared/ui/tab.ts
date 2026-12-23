export interface Tab {
	id: string;
	label: string;
	/** Where it leads: a link; without one, the tab calls onSelect. */
	href?: string;
}
