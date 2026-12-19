<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookText,
    Building2,
    FileStack,
    FlaskConical,
    Gavel,
    LifeBuoy,
    ListChecks,
    Radar,
    SlidersHorizontal,
    TextCursorInput,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<{ radar_noi?: number }>();
const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Licitații', href: '/licitatii', icon: Gavel },
    { title: 'Radar licitații', href: '/radar', icon: Radar, badge: page.props.radar_noi || undefined },
    { title: 'Profilul firmei', href: '/profil-firma', icon: Building2 },
    { title: 'Ghid de utilizare', href: '/ajutor/ghid', icon: LifeBuoy },
]);

// Tot ce poate parametra firma singură, fără programare.
const configNavItems: NavItem[] = [
    { title: 'Tipuri de ofertă și șabloane', href: '/sabloane', icon: FileStack },
    { title: 'Biblioteca de texte', href: '/configurare/biblioteca', icon: BookText },
    { title: 'Câmpuri și extragere', href: '/configurare/campuri', icon: TextCursorInput },
    { title: 'Verificări', href: '/configurare/verificari', icon: ListChecks },
    { title: 'Setări', href: '/configurare/setari', icon: SlidersHorizontal },
    { title: 'Teste extragere', href: '/teste', icon: FlaskConical },
];

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('licitatii.index')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" label="Ofertare" />
            <NavMain :items="configNavItems" label="Configurare" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
