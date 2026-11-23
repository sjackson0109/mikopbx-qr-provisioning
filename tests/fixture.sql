create table m_ProvisioningTickets (
    id text not null unique, owner text not null, employee text not null, binding text not null,
    profile text not null, mode text not null, digest text unique, options text not null,
    created integer not null, expires integer not null, redeemed integer, revoked integer
);
create table m_ProvisioningRate (id text not null unique, bucket integer not null, hits integer not null);
create table m_ProvisioningSettings (id text not null unique, settings text not null);

