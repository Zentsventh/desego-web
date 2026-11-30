/** Admin rows vary by section and follow each section's backend schema. */
export type AdminRow = Record<string, any>;

export type AdminData = Record<string, any> & {
    allergens?: AdminRow[];
    branches?: AdminRow[];
    couriers?: AdminRow[];
    customers?: AdminRow[];
    ingredients?: AdminRow[];
    products?: AdminRow[];
    roles?: AdminRow[];
    tables?: AdminRow[];
    users?: AdminRow[];
};

export type AdminEditorData = Record<string, any>;

type AdminNavigationItem = {
    key: string;
    title: string;
    label?: string;
    permission?: string;
};

export type AdminPageProps = {
    section: string;
    title: string;
    module?: string;
    data?: AdminData;
    navigation?: AdminNavigationItem[];
    catalog?: AdminData;
    ingredients?: AdminRow[];
    auth?: {
        user?: {
            id?: number;
            name?: string;
            role_code?: string;
            role_name?: string;
            permissions?: string[];
        } | null;
    };
    flash?: { success?: string; error?: string; [key: string]: any };
};
