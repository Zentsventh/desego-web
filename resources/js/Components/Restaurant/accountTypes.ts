export type AccountOrderItem = {
    id: number;
    product_id: number;
    product_name: string;
    quantity: number;
    unit_price: number | string;
    line_total: number | string;
    notes?: string | null;
    selected_options?: Array<{ id: number; name: string }>;
};
export type AccountOrder = {
    id: number;
    order_number: string;
    order_type: string;
    table_label?: string | null;
    notes?: string | null;
    status: string;
    payment_status?: string;
    payment_method?: string;
    payment_preference?: string;
    subtotal: number | string;
    discount?: number | string;
    promotion_code?: string | null;
    total: number | string;
    created_at: string;
    has_dining_session?: boolean;
    online_payment_pending?: boolean;
    online_payment_declined?: boolean;
    latest_payment_attempt_status?: string;
    items: AccountOrderItem[];
    invoice?: {
        document_type?: string;
        document_number?: string;
        buyer_name?: string;
        buyer_document_type?: string;
        buyer_document?: string;
        total_amount?: number | string;
    } | null;
    delivery?: {
        recipient_phone?: string;
        address_line?: string;
        zone?: string;
        delivery_status?: string;
    } | null;
    reviewed_product_ids?: number[];
};
export type AccountProduct = {
    id: number;
    code?: string;
    name: string;
    category?: string;
    slug?: string;
    description?: string;
    price: number | string;
    image?: string | null;
    image_url?: string | null;
    can_order?: boolean;
    status?: string;
    times_ordered?: number;
    total_quantity?: number;
};
export type AccountReservation = {
    id: number;
    reservation_code?: string;
    table_id?: number;
    guest_count: number;
    reservation_at: string;
    status: string;
    can_cancel: boolean;
    can_reschedule: boolean;
    notes?: string | null;
    advance_amount?: number | string;
    payment_status?: string;
    tables?: Array<{ label: string; zone?: string | null } | string>;
    seating?: { label?: string; [key: string]: unknown };
};
export type AccountData = {
    customer: {
        id?: number;
        full_name: string;
        phone?: string | null;
        document_type?: string | null;
        document_number?: string | null;
        birth_date?: string | null;
        avatar_url?: string | null;
        customer_code?: string | null;
        email?: string | null;
        canal_contacto_preferido?: string | null;
        email_verified_at?: string | null;
        phone_verified_at?: string | null;
    };
    niubiz_available: boolean;
    payment_method_options: Array<{
        type: string;
        code: string;
        title: string;
        scope_label: string;
        description: string;
        modalities: string[];
        requires_change_amount: boolean;
        available: boolean;
    }>;
    stats: Record<string, number>;
    orders: AccountOrder[];
    frequent_products: AccountProduct[];
    addresses: Array<{
        id: number;
        label?: string;
        recipient_name?: string;
        phone?: string;
        address_line: string;
        reference?: string;
        district?: string;
        latitude?: number | string | null;
        longitude?: number | string | null;
        is_default?: boolean;
    }>;
    payment_methods: Array<{
        id: number | string;
        type: string;
        code: string;
        label?: string;
        holder_name?: string;
        phone?: string;
        brand?: string;
        last4?: string;
        expiry?: string;
        notes?: string;
        scope_label?: string;
        is_default?: boolean;
        change_amount?: number | string;
    }>;
    reservations: AccountReservation[];
    loyalty: {
        points_balance: number;
        lifetime_earned: number;
        lifetime_redeemed: number;
        tier: string;
        next_tier?: string | null;
        points_to_next_tier: number;
        rewards: Array<{
            id: number;
            reward_code?: string;
            name: string;
            description?: string;
            reward_type: string;
            points_cost: number;
            discount_amount?: number | string;
        }>;
        redemptions: Array<{
            id: number;
            redemption_code: string;
            points_spent: number;
            status: string;
            issued_at: string;
            used_at?: string | null;
            reward_name: string;
        }>;
        transactions: Array<{
            id: number;
            transaction_type: string;
            points_delta: number;
            balance_after: number;
            description?: string;
            created_at: string;
        }>;
    };
    favorite_ids?: number[];
    favorites: AccountProduct[];
    consentimientos?: Array<{
        id: number;
        finalidad: string;
        concedido: boolean;
        registrado_en?: string | null;
        revocado_en?: string | null;
    }>;
    solicitudes_privacidad?: Array<{
        id: number;
        tipo: string;
        estado: string;
        solicitada_en?: string | null;
        atendida_en?: string | null;
    }>;
    reviews: Array<{
        id: number;
        order_id: number;
        product_id: number;
        product_name?: string;
        rating: number;
        title?: string;
        comment?: string;
        photo_url?: string | null;
        created_at: string;
        admin_reply?: string | null;
        status?: string;
    }>;
    tickets: Array<{
        id: number;
        ticket_number: string;
        subject: string;
        attachment_url?: string | null;
        category: string;
        priority: string;
        status: string;
        created_at: string;
        messages?: Array<{
            id: number;
            author_name: string;
            message: string;
            attachment_url?: string | null;
            is_customer_message: boolean;
            created_at?: string;
        }>;
    }>;
    preferences: {
        show_notification_badge: boolean;
        desktop_notifications: boolean;
        sound_notifications: boolean;
        order_emails: boolean;
        promo_emails: boolean;
        preferred_payment: string;
    };
};
export type AccountPageProps = {
    account: AccountData;
    auth?: {
        user?: {
            role_code?: string;
            role_name?: string;
            name?: string;
            email?: string;
        } | null;
    };
    flash?: {
        success?: string;
        error?: string;
        result?: { type?: string; [key: string]: unknown };
    };
};
export type AccountConfirmation = {
    type: string;
    tone?: string;
    orderId?: number;
    onConfirm?: () => void;
    title?: string;
    message?: string;
    confirmLabel?: string;
};
