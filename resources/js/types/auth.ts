export type User = {
    id: string;
    name: string;
    email: string;
    isSuperuser: boolean;
    avatar?: string;
};

export type Auth = {
    user: User;
};
