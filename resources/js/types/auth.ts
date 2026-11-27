/**
 * Usuario autenticado tal como lo comparte HandleInertiaRequests (lista blanca).
 * No incluye datos personales ni de planilla: no agregues campos aquí sin agregarlos allá.
 */
export type User = {
    id: number;
    name: string;
    lastname: string | null;
    email: string;
    email_verified_at: string | null;
    branch_id: number | null;
    branch_name?: string | null;
    role: string;
    avatar?: string | null;
    permissions: string[];
    roles: string[];
};

export type Auth = {
    user: User;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
